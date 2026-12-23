<?php

namespace App\Services;

use App\Models\Brand;
use App\Models\BrandContact;
use App\Models\CompanyCandidate;
use App\Models\CrawlJob;
use App\Models\CrawlSource;
use App\Models\DiscoveryBatch;
use App\Models\Product;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

/**
 * Continuous company discovery across Europe.
 *
 *  search (agent discover-brands --vet) → vetted candidates → batch of N companies →
 *  crawl each company (discover + process-pending until its queue is empty) + contacts →
 *  batch "ready" → admin approves in Filament → products published → next batch.
 */
class CompanyDiscovery
{
    public const SEARCH_TAG = 'company-discovery';

    /** One scheduler tick. Returns a short log for the console. */
    public function tick(): array
    {
        $log = [];
        if (! config('wasser.discovery.enabled')) {
            return ['discovery disabled'];
        }
        $log[] = $this->keepSearching();

        $batch = DiscoveryBatch::where('status', '!=', 'approved')->orderBy('number')->first();
        if (! $batch) {
            $batch = DiscoveryBatch::create(['number' => (int) DiscoveryBatch::max('number') + 1, 'status' => 'crawling']);
            $log[] = "batch {$batch->number} opened";
        }
        if ($batch->status === 'crawling') {
            $log = array_merge($log, $this->advance($batch));
        }

        return array_filter($log);
    }

    /** Queue the next search query while too few vetted candidates are waiting. */
    public function keepSearching(): ?string
    {
        if ($blocked = self::searchBlocked()) {
            return "search paused: {$blocked}";
        }
        $perDay = (int) config('wasser.discovery.max_searches_per_day');
        if ($perDay > 0 && CrawlJob::whereNull('crawl_source_id')->where('created_at', '>=', now()->startOfDay())
            ->get()->filter(fn ($j) => ($j->command[0] ?? null) === 'discover-brands')->count() >= $perDay) {
            return "search paused: daily limit of {$perDay} searches reached";
        }
        $waiting = CompanyCandidate::where('status', 'candidate')->count();
        if ($waiting >= config('wasser.discovery.candidate_buffer')) {
            return null;
        }
        $open = CrawlJob::whereNull('crawl_source_id')->whereIn('status', ['queued', 'running'])->get();
        if ($open->contains(fn ($j) => in_array($j->command[0] ?? null, ['discover-brands', 'vet-companies'], true))) {
            return null;
        }
        // Companies left unvetted (classifier or homepage unreachable) are checked again once a day for a week. An hourly
        // re-check never ended without the AI, and no new search was queued behind it.
        $unvetted = CompanyCandidate::where('status', 'unvetted')->where('updated_at', '<', now()->subDay())
            ->where('created_at', '>', now()->subWeek())->orderBy('id')->limit(20)->pluck('domain');
        if ($unvetted->isNotEmpty()) {
            CompanyCandidate::whereIn('domain', $unvetted)->update(['updated_at' => now()]);
            CrawlJob::create(['crawl_source_id' => null, 'status' => 'queued', 'command' => ['vet-companies', '--domains', $unvetted->implode(',')]]);

            return 'vet queued: '.$unvetted->count().' companies';
        }
        $queries = config('wasser.discovery.queries');
        $cursor = (int) Cache::get('discovery.query_cursor', 0);
        if ($cursor >= count($queries) * 3) {
            return null; // every query ran three times (pages 1-3 are not supported by the agent yet): wait for new ones
        }
        [$country, $language, $query] = $queries[$cursor % count($queries)];
        Cache::forever('discovery.query_cursor', $cursor + 1);
        CrawlJob::create(['crawl_source_id' => null, 'status' => 'queued', 'command' => [
            'discover-brands', '--query', $query, '--country', $country, '--language', $language,
            '--region', 'europe', '--search-limit', '20', '--vet',
        ]]);

        return "search queued: {$country}/{$language} {$query}";
    }

    /** Paid search out of credits or rate limited: the reason while new searches wait, else null. */
    public static function searchBlocked(): ?string
    {
        return Cache::get('discovery.search_blocked');
    }

    /** A failure that another try later can fix: no credits (402), rate limit (429), network or server errors. */
    public static function transientFailure(CrawlJob $job): bool
    {
        return $job->status === 'failed'
            && (bool) preg_match('/\b(402|429|502|503|504)\b|Payment Required|insufficient|credits|Too Many Requests|ConnectionError|ConnectTimeout|ReadTimeout|Temporary failure|Max retries/i', (string) $job->log);
    }

    /** Store search hits from a discover-brands job. */
    public function ingestCandidates(array $hits, ?string $country, ?string $language, ?string $query): int
    {
        $known = Brand::whereNotNull('website')->pluck('website')
            ->map(fn ($w) => self::host($w))->filter()->flip();
        // the same company under another domain (krusta.at / krusta-wasserfilter.de) is a duplicate
        $knownNames = Brand::pluck('name')->map(fn ($n) => self::nameKey($n))->filter()
            ->merge(CompanyCandidate::whereNotIn('status', ['rejected', 'unvetted'])->pluck('name')->map(fn ($n) => self::nameKey($n))->filter())
            ->flip();
        // the national site of a brand that is already here (ecowater.be / ecowater.it)
        // and "ecowater-systems.it": the first word counts too, unless it is a word of the trade
        $knownLabels = $known->keys()->map(fn ($h) => self::siteLabel($h))
            ->flatMap(fn ($l) => [$l, explode('-', $l)[0]])
            ->filter(fn ($l) => strlen($l) >= 6 && ! preg_match('/^(wasser\w*|water|filter|osmose\w*|osmosis|umkehrosmose\w*|aquatec|trinkwasser|adoucisseur\w*|depura\w*|tratamiento\w*|filtration)$/', $l))->flip();
        $minConfidence = config('wasser.discovery.min_confidence');
        $new = 0;
        foreach ($hits as $hit) {
            $domain = self::host($hit['domain'] ?? $hit['url'] ?? '');
            if (! $domain) {
                continue;
            }
            $vet = (array) ($hit['vet'] ?? []);
            $existing = CompanyCandidate::where('domain', $domain)->first();
            if ($existing && ! ($existing->status === 'unvetted' && ($vet['kind'] ?? 'unknown') !== 'unknown')) {
                if (empty($hit['revet'])) {
                    $existing->increment('hits');
                }

                continue;
            }
            $isBrand = in_array($vet['kind'] ?? null, ['manufacturer', 'brand'], true)
                && ($vet['sells_own_water_treatment_systems'] ?? false)
                && (float) ($vet['confidence'] ?? 0) >= $minConfidence;
            $status = match (true) {
                ! empty($hit['known']) || $known->has($domain) => 'existing',
                $isBrand && $knownLabels->has(self::siteLabel($domain)) => 'existing',
                $isBrand && ($nk = self::nameKey((string) ($vet['brand_name'] ?? ''))) && $knownNames->has($nk) => 'existing',
                ! self::european($domain, (string) ($vet['country'] ?? '')) => 'rejected',
                ! $vet || ($vet['kind'] ?? 'unknown') === 'unknown' => 'unvetted',
                $isBrand => 'candidate',
                default => 'rejected',
            };
            $vetCountry = strtoupper((string) ($vet['country'] ?? ''));
            $attributes = [
                'domain' => $domain,
                'name' => Str::limit(trim((string) ($vet['brand_name'] ?? $hit['brand'] ?? $domain)) ?: $domain, 80, ''),
                'country' => strlen($vetCountry) === 2 ? $vetCountry : (strlen((string) $country) === 2 && $country !== 'ALL' ? $country : null),
                'language' => $language,
                'kind' => $vet['kind'] ?? null,
                'confidence' => isset($vet['confidence']) ? min(1, max(0, (float) $vet['confidence'])) : null,
                'score' => (int) round(((float) ($vet['confidence'] ?? 0)) * 100) + (($vet['kind'] ?? '') === 'manufacturer' ? 10 : 0),
                'title' => Str::limit((string) ($hit['title'] ?? ''), 250, ''),
                'description' => $hit['description'] ?? null,
                'reason' => Str::limit((string) ($vet['reason'] ?? ''), 250, ''),
                'source_query' => Str::limit((string) $query, 250, ''),
                'source_url' => $hit['url'] ?? null,
                'status' => $status,
            ];
            if ($existing) {
                $existing->update(array_filter($attributes, fn ($v) => $v !== null && $v !== '')); // re-vetted
            } else {
                CompanyCandidate::create($attributes);
                $new++;
            }
            if ($status === 'candidate' && ($key = self::nameKey($attributes['name']))) {
                $knownNames->put($key, true);
            }
        }

        return $new;
    }

    /** "ecowater" for www.ecowater.be and fr.ecowater.com. */
    private static function siteLabel(string $host): string
    {
        $labels = explode('.', preg_replace('/^www\./', '', mb_strtolower($host)));
        while (count($labels) > 2 && (strlen($labels[0]) === 2 || in_array($labels[0], ['shop', 'store'], true))) {
            array_shift($labels);
        }

        return $labels[0];
    }

    /** Move a crawling batch forward: fill it, follow progress, mark it ready. */
    public function advance(DiscoveryBatch $batch): array
    {
        $log = [];
        $size = config('wasser.discovery.batch_size');
        foreach ($batch->companies()->where('status', 'crawling')->get() as $company) {
            $state = $this->progress($company);
            if ($state !== 'crawling') {
                $log[] = "{$company->name}: {$state} ({$company->products_count} products)";
            }
        }

        // a company published one by one (approved) still fills its place in the batch
        $good = $batch->companies()->whereIn('status', ['ready', 'approved'])->count();
        $crawling = $batch->companies()->where('status', 'crawling')->count();
        $free = $size - $good - $crawling;
        if ($free > 0) {
            $next = CompanyCandidate::where('status', 'candidate')->orderByDesc('score')->orderByDesc('hits')->orderBy('id')->limit($free)->get();
            foreach ($next as $candidate) {
                if ($this->start($batch, $candidate)) {
                    $log[] = "{$candidate->name} added to batch {$batch->number}";
                    $crawling++;
                }
            }
        }

        // a company published one by one (approved) still fills its place in the batch
        $good = $batch->companies()->whereIn('status', ['ready', 'approved'])->count();
        $exhausted = $crawling === 0 && ! CompanyCandidate::where('status', 'candidate')->exists() && $this->searchExhausted();
        if ($good >= $size || ($exhausted && $good > 0)) {
            $batch->update(['status' => 'ready', 'ready_at' => now()]);
            $this->notify($batch);
            $log[] = "batch {$batch->number} ready for approval ({$good} companies)";
        }

        return $log;
    }

    private function searchExhausted(): bool
    {
        return (int) Cache::get('discovery.query_cursor', 0) >= count(config('wasser.discovery.queries')) * 3;
    }

    /** Create the hidden brand and crawl source for a candidate and queue its jobs. */
    public function start(DiscoveryBatch $batch, CompanyCandidate $candidate): bool
    {
        return DB::transaction(function () use ($batch, $candidate) {
            $slug = Str::slug($candidate->name) ?: Str::slug($candidate->domain);
            $brand = Brand::where('slug', $slug)->orWhereRaw('LOWER(name) = ?', [mb_strtolower($candidate->name)])->first();
            if ($brand && $brand->discovery_status === null
                && ($brand->products()->published()->exists() || $brand->members()->approved()->exists())) {
                $candidate->update(['status' => 'existing', 'brand_id' => $brand->id, 'reason' => 'Brand already on the site']);

                return false;
            }
            // the same company already crawled or on the site under another domain (APIC / Apic)
            $key = self::nameKey($candidate->name);
            if ($key) {
                $twin = CompanyCandidate::where('id', '!=', $candidate->id)->whereIn('status', ['crawling', 'ready', 'approved'])->get()
                    ->first(fn ($c) => self::nameKey($c->name) === $key);
                $twinBrand = $brand ? null : Brand::whereNull('discovery_status')->get()->first(fn ($b) => self::nameKey($b->name) === $key && $b->products()->published()->exists());
                if ($twin || $twinBrand) {
                    $candidate->update(['status' => 'existing', 'reason' => 'Same company as '.($twin?->domain ?? $twinBrand->name)]);

                    return false;
                }
            }
            $brand ??= Brand::create(['slug' => $slug, 'name' => $candidate->name, 'extra' => ['created_by' => 'discovery']]);
            $brand->update([
                'website' => $brand->website ?: $candidate->url(),
                'country' => $brand->country ?: $candidate->country,
                'discovery_status' => 'pending',
            ]);
            $source = CrawlSource::create([
                'name' => $candidate->name.' (Partie '.$batch->number.')',
                'brand_id' => $brand->id,
                'kind' => 'domain',
                'url' => $candidate->url(),
                'active' => true,
                'frequency_hours' => 168,
                'priority' => 20,
                'next_run_at' => now()->addDays(7),
            ]);
            CrawlJob::create(['crawl_source_id' => $source->id, 'status' => 'queued', 'command' => $source->command()]);
            CrawlJob::create(['crawl_source_id' => $source->id, 'status' => 'queued', 'command' => ['contacts', '--domain', $candidate->url()]]);
            $candidate->update(['status' => 'crawling', 'discovery_batch_id' => $batch->id, 'brand_id' => $brand->id, 'crawl_source_id' => $source->id]);

            return true;
        });
    }

    /** crawling | ready | empty */
    public function progress(CompanyCandidate $company): string
    {
        $source = $company->source;
        if (! $source) {
            $company->update(['status' => 'empty', 'reason' => 'crawl source missing']);

            return 'empty';
        }
        $jobs = $source->jobs()->orderBy('id')->get();
        if ($jobs->isEmpty() || $jobs->contains(fn ($j) => in_array($j->status, ['queued', 'running'], true))) {
            return 'crawling';
        }
        // the crawl failed for a reason outside the company (402 no credits, 429, network): never close it as
        // empty; try the same command again later, a few times
        $last = $jobs->last();
        if (self::transientFailure($last) && $company->products_count == 0) {
            $tries = $jobs->filter(fn ($j) => ($j->command[0] ?? null) === ($last->command[0] ?? null) && $j->status === 'failed')->count();
            if ($tries < 4) {
                if ($last->finished_at && $last->finished_at->lt(now()->subMinutes(30 * $tries)) && ! self::searchBlocked()) {
                    CrawlJob::create(['crawl_source_id' => $source->id, 'status' => 'queued', 'command' => $last->command]);
                }
                $company->update(['reason' => 'crawl failed, retrying: '.mb_substr(trim(strtok((string) $last->log, "\n") ?: ''), 0, 180)]);

                return 'crawling';
            }
        }
        if ($this->continueCrawl($company)) {
            return 'crawling'; // pages left: never close a company with an unfinished queue
        }
        $this->refreshCounts($company);
        $company->refresh();
        $status = $company->products_count > 0 ? 'ready' : 'empty';
        $company->update(['status' => $status]);

        return $status;
    }

    /** A card arrived late (publish backlog): a company closed as empty becomes ready again. */
    public function productArrived(?int $brandId): void
    {
        if (! $brandId) {
            return;
        }
        foreach (CompanyCandidate::where('brand_id', $brandId)->whereIn('status', ['empty', 'crawling', 'ready'])->get() as $company) {
            $this->refreshCounts($company);
            if ($company->status === 'empty' && $company->fresh()->products_count > 0) {
                $company->update(['status' => 'ready', 'reason' => null]);
            }
        }
    }

    public function refreshCounts(CompanyCandidate $company): void
    {
        if (! $company->brand_id) {
            return;
        }
        // only real systems count: a company with nothing but parts or installation reports must not fill a batch place
        $gate = app(PublishGate::class);
        $products = Product::where('brand_id', $company->brand_id)->get()
            ->filter(fn (Product $p) => $p->status === Product::STATUS_PUBLISHED || $gate->passes($p))->pluck('id');
        $company->update([
            'products_count' => $products->count(),
            'filters_count' => \App\Models\ReplacementFilter::whereIn('product_id', $products)->count(),
            'contacts_count' => BrandContact::where('brand_id', $company->brand_id)->count(),
        ]);
    }

    /** Called when the agent reports a job. */
    public function afterJob(CrawlJob $job): void
    {
        $stats = (array) ($job->stats ?? []);
        $command = (array) ($job->command ?? []);

        // Gemini out of credits: the agent falls back to rules; Agent live says so
        $text = (string) $job->log.' '.json_encode($stats);
        if (preg_match('/(prepayment credits are depleted|AI unavailable: [^"]*(402|depleted|quota|billing))/i', $text, $ai)) {
            Cache::put('discovery.ai_blocked', mb_substr($ai[0], 0, 160).' ('.now()->format('d.m. H:i').' UTC)', now()->addHours(6));
        }
        if (($command[0] ?? null) === 'discover-brands' && self::transientFailure($job)) {
            // no credits or rate limited: no new searches for six hours, the reason shows on Agent live
            preg_match('/[^\n]*(402|429|Payment Required|insufficient|credits|Too Many Requests)[^\n]*/i', (string) $job->log, $m);
            Cache::put('discovery.search_blocked', mb_substr(trim($m[0] ?? 'search failed'), 0, 200).' (until '.now()->addHours(6)->format('d.m. H:i').' UTC)', now()->addHours(6));
        }
        if (in_array($command[0] ?? null, ['discover-brands', 'vet-companies'], true) && ! empty($stats['brands'])) {
            $this->ingestCandidates((array) $stats['brands'], $stats['country'] ?? self::arg($command, '--country'),
                self::arg($command, '--language'), $stats['query'] ?? self::arg($command, '--query'));
        }

        $source = $job->source;
        if (! $source) {
            return;
        }

        if (($command[0] ?? null) === 'contacts' && isset($stats['contacts']) && $source->brand_id) {
            $this->saveContacts($source->brand_id, (array) $stats['contacts']);
        }

        // Keep crawling a discovery company until its queue is empty.
        $company = CompanyCandidate::where('crawl_source_id', $source->id)->where('status', 'crawling')->first();
        if ($company && in_array($command[0] ?? null, ['discover', 'process-pending'], true) && $job->status === 'done') {
            $this->continueCrawl($company);
        }
    }

    /** Queue the next process-pending run while pages are left. A queued contacts job does not count. */
    public function continueCrawl(CompanyCandidate $company): bool
    {
        $source = $company->source;
        if (! $source) {
            return false;
        }
        $crawlJobs = $source->jobs()->get()->filter(fn ($j) => in_array($j->command[0] ?? null, ['discover', 'process-pending'], true));
        if ($crawlJobs->contains(fn ($j) => in_array($j->status, ['queued', 'running'], true))) {
            return true;
        }
        $last = $crawlJobs->where('status', 'done')->sortByDesc('id')->first();
        // the job limit counts the current round only: jobs since the latest discover (a reopened company
        // with nine old jobs still gets its full round)
        $since = (int) $crawlJobs->filter(fn ($j) => ($j->command[0] ?? null) === 'discover')->max('id');
        $round = $crawlJobs->filter(fn ($j) => $j->id >= $since)->count();
        if ($last && (int) (($last->stats ?? [])['remaining'] ?? 0) <= 0
            && $round < config('wasser.discovery.max_jobs_per_company')) {
            // the queue is done but discovery left pages out (more than --max-products): discover the next ones
            $discover = $crawlJobs->filter(fn ($j) => ($j->command[0] ?? null) === 'discover' && $j->status === 'done')->sortByDesc('id')->first();
            if ($discover && (int) (($discover->stats ?? [])['left'] ?? 0) > 0
                && ! $crawlJobs->contains(fn ($j) => ($j->command[0] ?? null) === 'discover' && $j->id > $discover->id)) {
                CrawlJob::create(['crawl_source_id' => $source->id, 'status' => 'queued', 'command' => $discover->command]);

                return true;
            }
        }
        if (! $last || (int) (($last->stats ?? [])['remaining'] ?? 0) <= 0
            || $round >= config('wasser.discovery.max_jobs_per_company')) {
            return false;
        }
        CrawlJob::create(['crawl_source_id' => $source->id, 'status' => 'queued',
            'command' => ['process-pending', '--domain', $source->url, '--limit', '10']]);

        return true;
    }

    public function saveContacts(int $brandId, array $contacts): int
    {
        $saved = 0;
        foreach ($contacts as $c) {
            $email = mb_strtolower(trim((string) ($c['email'] ?? ''))) ?: null;
            $phone = trim((string) ($c['phone'] ?? '')) ?: null;
            if (! $email && ! $phone) {
                continue;
            }
            $match = BrandContact::where('brand_id', $brandId)
                ->where(fn ($q) => $email ? $q->where('email', $email) : $q->whereNull('email')->where('phone', $phone))->first();
            $data = array_filter([
                'name' => Str::limit((string) ($c['name'] ?? ''), 250, '') ?: null,
                'role' => Str::limit((string) ($c['role'] ?? ''), 250, '') ?: null,
                'email' => $email,
                'phone' => $phone ? Str::limit($phone, 40, '') : null,
                'kind' => in_array($c['kind'] ?? '', ['general', 'sales', 'b2b', 'press', 'support', 'management', 'other'], true) ? $c['kind'] : 'general',
                'source_url' => $c['source_url'] ?? null,
            ], fn ($v) => $v !== null);
            $match ? $match->update($data) : BrandContact::create($data + ['brand_id' => $brandId]);
            $saved++;
        }
        $brand = Brand::find($brandId);
        if ($brand && ! $brand->contact_email) {
            $role = BrandContact::where('brand_id', $brandId)->whereNotNull('email')->whereNull('name')->orderBy('id')->first();
            if ($role) {
                $brand->update(['contact_email' => $role->email, 'contact_source' => $role->source_url]);
            }
        }

        return $saved;
    }

    /** Publish the batch: every ready company's review products go live and its brand becomes public. */
    public function approve(DiscoveryBatch $batch, ?User $user = null): int
    {
        $published = 0;
        DB::transaction(function () use ($batch, $user, &$published) {
            foreach ($batch->companies()->whereIn('status', ['ready', 'crawling'])->get() as $company) {
                if ($company->status === 'crawling') {
                    continue; // still running: stays in the batch, approve later from the company row
                }
                $published += $this->approveCompany($company);
            }
            $batch->update(['status' => 'approved', 'approved_at' => now(), 'approved_by' => $user?->id]);
        });

        return $published;
    }

    public function approveCompany(CompanyCandidate $company): int
    {
        $n = 0;
        if ($company->brand_id) {
            // only cards that pass the gate go live; parts, section pages, duplicates … stay in review
            $gate = app(PublishGate::class);
            foreach (Product::where('brand_id', $company->brand_id)->where('status', Product::STATUS_REVIEW)->orderBy('id')->get() as $product) {
                if ($gate->passes($product)) {
                    $product->update(['status' => Product::STATUS_PUBLISHED]);  // one by one: a twin published just now is seen
                    $n++;
                }
            }
            if ($n === 0 && ! Product::where('brand_id', $company->brand_id)->published()->exists()) {
                $company->update(['reason' => 'nothing to publish: every card is held by the publish gate']);

                return 0; // the brand stays hidden
            }
            Brand::whereKey($company->brand_id)->update(['discovery_status' => null]);
        }
        $company->update(['status' => 'approved']);

        return $n;
    }

    /** Crawl a company again (e.g. after an agent fix). */
    public function reopen(CompanyCandidate $company): void
    {
        $source = $company->source;
        if (! $source) {
            return;
        }
        $company->update(['status' => 'crawling']);
        $source->update(['active' => true]);
        CrawlJob::create(['crawl_source_id' => $source->id, 'status' => 'queued', 'command' => $source->command()]);
        if (! BrandContact::where('brand_id', $company->brand_id)->exists()) {
            CrawlJob::create(['crawl_source_id' => $source->id, 'status' => 'queued', 'command' => ['contacts', '--domain', $source->url]]);
        }
        if ($company->batch && $company->batch->status === 'ready') {
            $company->batch->update(['status' => 'crawling', 'ready_at' => null]);
        }
    }

    public function declineCompany(CompanyCandidate $company): void
    {
        if ($company->brand_id) {
            Brand::whereKey($company->brand_id)->where('discovery_status', 'pending')->update(['discovery_status' => 'declined']);
        }
        if ($company->crawl_source_id) {
            CrawlSource::whereKey($company->crawl_source_id)->update(['active' => false]);
            CrawlJob::where('crawl_source_id', $company->crawl_source_id)->where('status', 'queued')->update(['status' => 'failed', 'log' => 'Company declined']);
        }
        $company->update(['status' => 'declined']);
        // the batch goes back to collecting so a replacement is crawled
        if ($company->batch && $company->batch->status === 'ready') {
            $company->batch->update(['status' => 'crawling', 'ready_at' => null]);
        }
    }

    private function notify(DiscoveryBatch $batch): void
    {
        if ($batch->notified_at) {
            return;
        }
        $to = config('wasser.admin_email');
        if ($to) {
            $lines = $batch->companies()->where('status', 'ready')->get()
                ->map(fn ($c) => "- {$c->name} ({$c->domain}, {$c->country}): {$c->products_count} Systeme, {$c->filters_count} Ersatzfilter, {$c->contacts_count} Kontakte")->implode("\n");
            try {
                Mail::raw("Partie {$batch->number} ist bereit zur Prüfung:\n\n{$lines}\n\n".url('/admin/discovery-batches/'.$batch->id.'/edit'),
                    fn ($m) => $m->to($to)->subject("Wasser.Market: Partie {$batch->number} bereit zur Freigabe"));
            } catch (\Throwable $e) {
                report($e);
            }
        }
        $batch->update(['notified_at' => now()]);
    }

    /**
     * Candidates accepted under older rules: outside Europe → rejected (waiting) or declined (crawling, without cards);
     * page titles as names ("Home", "Fabricante Ósmosis Inversa") → name from the domain. Nothing is deleted.
     */
    public function recheckCandidates(): array
    {
        $log = [];
        foreach (CompanyCandidate::whereIn('status', ['candidate', 'crawling', 'empty', 'unvetted'])->get() as $company) {
            if (! self::european($company->domain, (string) $company->country)) {
                if ($company->status === 'crawling' && $company->products_count > 0) {
                    $log[] = "kept (has cards): {$company->name}";
                } elseif ($company->status === 'crawling') {
                    $this->declineCompany($company);
                    $company->update(['reason' => 'outside Europe']);
                    $log[] = "declined (outside Europe): {$company->domain}";
                } else {
                    $company->update(['status' => 'rejected', 'reason' => 'outside Europe']);
                    $log[] = "rejected (outside Europe): {$company->domain}";
                }

                continue;
            }
            if (self::titleLikeName($company->name)) {
                $name = self::nameFromDomain($company->domain);
                $old = $company->name;
                $company->update(['name' => $name]);
                if ($company->brand_id) {
                    Brand::whereKey($company->brand_id)->whereNotNull('discovery_status')->update(['name' => $name]);
                }
                if ($company->crawl_source_id) {
                    // queued jobs must send cards under the new brand name, or the site would create a second brand
                    $source = CrawlSource::find($company->crawl_source_id);
                    $source?->update(['name' => str_replace($old, $name, $source->name)]);
                    foreach (CrawlJob::where('crawl_source_id', $company->crawl_source_id)->where('status', 'queued')->get() as $job) {
                        $command = (array) $job->command;
                        $i = array_search('--brand', $command, true);
                        if ($i !== false && isset($command[$i + 1])) {
                            $command[$i + 1] = $name;
                            $job->update(['command' => $command]);
                        }
                    }
                }
                $log[] = "renamed: {$company->domain} → {$name}";
            }
        }

        return $log;
    }

    public static function titleLikeName(?string $name): bool
    {
        $name = trim((string) $name);

        return $name === '' || mb_strlen($name) > 40 || str_word_count($name) > 4
            || (bool) preg_match('/^(home|startseite|accueil|inicio|willkommen|welcome|benvenuti|homepage)$/iu', $name)
            || (bool) preg_match('/\b(fabricante|manufacturer|depuratore|addolcitori|ósmosis|osmosis|osmoseur|adoucisseurs?|mejor|best|leading)\b/iu', $name);
    }

    public static function nameFromDomain(string $domain): string
    {
        $label = Str::before(preg_replace('/^www\./', '', strtolower($domain)), '.');

        return collect(explode('-', $label))->filter()->map(fn ($p) => ucfirst($p))->implode(' ') ?: $domain;
    }

    /** The portal covers European companies: a .mx shop or a seat in CN is out of scope. */
    public static function european(string $domain, string $country = ''): bool
    {
        $europe = ['AT', 'BE', 'BG', 'CH', 'CY', 'CZ', 'DE', 'DK', 'EE', 'ES', 'FI', 'FR', 'GB', 'UK', 'GR', 'HR', 'HU', 'IE', 'IS', 'IT',
            'LI', 'LT', 'LU', 'LV', 'MT', 'NL', 'NO', 'PL', 'PT', 'RO', 'SE', 'SI', 'SK'];
        $country = strtoupper(trim($country));
        if (strlen($country) === 2 && ! in_array($country, $europe, true)) {
            return false;
        }
        // only national zones of countries outside Europe exclude; .com, .earth, .water, .online … are neutral
        $tld = strtolower((string) Str::afterLast($domain, '.'));
        $outside = ['mx', 'cn', 'us', 'ae', 'in', 'br', 'ar', 'cl', 'co.za', 'za', 'au', 'nz', 'ca', 'jp', 'kr', 'tw', 'hk', 'sg',
            'my', 'th', 'vn', 'id', 'ph', 'pk', 'bd', 'tr', 'ru', 'by', 'ua', 'kz', 'ir', 'iq', 'sa', 'qa', 'kw', 'om', 'bh', 'eg',
            'ma', 'dz', 'tn', 'ng', 'ke', 'gh', 'pe', 've', 'ec', 'uy', 'py', 'bo', 'gt', 'cr', 'pa', 'do', 'cu', 'il', 'lk', 'np'];

        return ! in_array($tld, $outside, true);
    }

    /** "Krusta GmbH" and "KRUSTA" are one company. */
    public static function nameKey(?string $name): ?string
    {
        $key = preg_replace('/\b(gmbh|ag|kg|ltd|inc|sa|srl|bv|co|e\.?k\.?|ohg|ug|wasser(technik|filter)?|water)\b/u', '', mb_strtolower((string) $name));
        $key = preg_replace('/[^\p{L}\p{N}]+/u', '', (string) $key);

        return mb_strlen((string) $key) >= 3 ? $key : null;
    }

    public static function host(?string $url): ?string
    {
        $url = trim((string) $url);
        if ($url === '') {
            return null;
        }
        $host = parse_url(str_contains($url, '://') ? $url : 'https://'.$url, PHP_URL_HOST);

        return $host ? preg_replace('/^www\./', '', mb_strtolower($host)) : null;
    }

    private static function arg(array $command, string $name): ?string
    {
        $i = array_search($name, $command, true);

        return $i === false ? null : ($command[$i + 1] ?? null);
    }
}
