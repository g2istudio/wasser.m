<?php

namespace Tests\Feature;

use App\Models\Product;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class AgentImportApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['wasser.import_api.key' => 'key', 'wasser.import_api.secret' => 'secret', 'wasser.import_api.default_status' => 'review']);
    }

    /** Same signing scheme as scripts/agent-runtime/sources/wasser_market_api.py */
    private function send(array $card, string $idempotencyKey, ?string $secret = 'secret', ?int $ts = null, string $path = '/api/imports/products')
    {
        $body = json_encode($card, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $ts = (string) ($ts ?? time());
        $nonce = (string) Str::uuid();
        $sig = hash_hmac('sha256', "{$ts}\n{$nonce}\n{$idempotencyKey}\n".hash('sha256', $body), $secret);

        return $this->call('POST', $path, [], [], [], [
            'CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json',
            'HTTP_AUTHORIZATION' => 'Bearer key', 'HTTP_IDEMPOTENCY_KEY' => $idempotencyKey,
            'HTTP_X_WASSER_TIMESTAMP' => $ts, 'HTTP_X_WASSER_NONCE' => $nonce,
            'HTTP_X_WASSER_SIGNATURE' => 'sha256='.$sig,
        ], $body);
    }

    private function card(): array
    {
        return [
            'canonical_product_id' => 'acme:ro-500', 'schema_version' => '2', 'taxonomy' => 'RO/UNDER_SINK_RO',
            'identity' => ['brand' => ['value' => 'Acme Water'], 'model' => ['value' => 'RO 500']],
            'performance' => ['rated_capacity_gpd' => ['value' => 500, 'unit' => 'GPD'], 'feed_tds_max' => ['value' => null]],
            'commercial' => ['current_price' => ['value' => 899], 'currency' => ['value' => 'EUR']],
            'sources' => ['manufacturer_url' => 'https://acme.example/ro-500'],
        ];
    }

    public function test_signed_card_creates_product_in_review_and_is_idempotent(): void
    {
        $this->send($this->card(), 'acme:ro-500:2')->assertCreated()
            ->assertJson(['ok' => true, 'action' => 'created', 'slug' => 'acme-water-ro-500', 'publication_status' => 'review']);

        $product = Product::where('slug', 'acme-water-ro-500')->firstOrFail();
        $this->assertSame('500 GPD', $product->specs['rated_capacity_gpd']);
        $this->assertArrayNotHasKey('feed_tds_max', $product->specs);
        $this->assertEquals(899, $product->price);
        $this->assertSame('Acme Water', $product->brand->name);

        $this->send($this->card(), 'acme:ro-500:2')->assertCreated()->assertJson(['replayed' => true]);
        $this->assertSame(1, Product::where('slug', 'acme-water-ro-500')->count());
    }

    public function test_certificates_and_filter_lifetimes_come_from_unmapped_attributes(): void
    {
        $card = $this->card() + ['unmapped_attributes' => [
            ['original_name' => 'Zertifizierungen', 'value' => 'NSF/ANSI 58 und 372', 'source_url' => 'https://acme.example/ro-500'],
            ['original_name' => 'lebensdauer des filters', 'value' => 'G5P700-CF 6 Mths G5P700-RO 24 Mths'],
            ['original_name' => 'Farbe', 'value' => 'weiß'],
        ]];
        $this->send($card, 'acme:ro-500:unmapped')->assertCreated();

        $product = Product::where('slug', 'acme-water-ro-500')->firstOrFail();
        $names = array_column($product->certificates(), 'name');
        $this->assertContains('NSF/ANSI 58', $names);
        $this->assertContains('NSF/ANSI 372', $names);
        $this->assertSame(['G5P700-CF' => 6.0, 'G5P700-RO' => 24.0], $product->replacementFilters()->orderBy('lifetime_months')->pluck('lifetime_months', 'name')->all());
    }

    public function test_bad_signature_and_stale_timestamp_are_rejected(): void
    {
        $this->send($this->card(), 'k1', 'wrong')->assertStatus(401);
        $this->send($this->card(), 'k2', 'secret', time() - 3600)->assertStatus(401);
        $this->assertSame(0, Product::count());
    }

    public function test_changes_to_published_products_become_drafts_but_prices_apply(): void
    {
        $this->send($this->card(), 'v1')->assertCreated();
        $product = Product::where('slug', 'acme-water-ro-500')->first();
        $product->update(['status' => 'published']);

        $card = $this->card();
        $card['commercial']['current_price']['value'] = 799;
        $card['performance']['rated_capacity_gpd']['value'] = 600;
        $this->send($card, 'v2')->assertOk()->assertJson(['changes_pending_review' => ['specs']]);

        $product->refresh();
        $this->assertEquals(799, $product->price);
        $this->assertSame('500 GPD', $product->specs['rated_capacity_gpd']);
        $this->assertSame([899.0, 799.0], $product->priceHistory()->pluck('price')->all());

        $draft = $product->drafts()->where('status', 'pending')->firstOrFail();
        $draft->apply();
        $this->assertSame('600 GPD', $product->fresh()->specs['rated_capacity_gpd']);
    }

    public function test_agent_worker_claims_and_reports_jobs(): void
    {
        $brand = \App\Models\Brand::create(['name' => 'Acme', 'slug' => 'acme', 'website' => 'https://acme.example']);
        $source = \App\Models\CrawlSource::create(['brand_id' => $brand->id, 'name' => 'Acme', 'kind' => 'domain', 'url' => 'https://acme.example', 'frequency_hours' => 24]);
        $this->artisan('wasser:schedule-crawls')->assertSuccessful();
        $this->assertSame(1, \App\Models\CrawlJob::where('status', 'queued')->count());

        $job = $this->send([], 'claim-1', path: '/api/agent/jobs/claim')->assertOk()->json('job');
        $this->assertNotNull($job);
        $this->assertNull($this->send([], 'claim-2', path: '/api/agent/jobs/claim')->assertOk()->json('job'));

        $this->send(['status' => 'done', 'log' => 'ok', 'stats' => ['found' => 3]], 'report-1', path: '/api/agent/jobs/'.$job['id'].'/report')->assertOk();
        $this->assertSame('done', $source->fresh()->last_status);
        $this->send([], 'claim-3', 'wrong', path: '/api/agent/jobs/claim')->assertUnauthorized();
    }

    public function test_stalled_running_job_is_requeued_once(): void
    {
        $source = \App\Models\CrawlSource::create(['name' => 'Alb', 'kind' => 'domain', 'url' => 'https://alb.example', 'frequency_hours' => 24]);
        $job = \App\Models\CrawlJob::create(['crawl_source_id' => $source->id, 'status' => 'running', 'started_at' => now()->subHours(2), 'command' => ['discover', '--brand', 'Alb']]);
        $claimed = $this->send([], 'claim-stale-1', path: '/api/agent/jobs/claim')->assertOk()->json('job');
        $this->assertSame($job->id, $claimed['id']);
        $this->assertStringContainsString('requeued after a stalled run', (string) $job->fresh()->log);
        \App\Models\CrawlJob::whereKey($job->id)->update(['started_at' => now()->subHours(3)]);
        $this->send([], 'claim-stale-2', path: '/api/agent/jobs/claim')->assertOk();
        $this->assertSame('failed', $job->fresh()->status);
    }

    public function test_company_discovery_batches_contacts_filters_and_approval(): void
    {
        \App\Support\Taxonomy::ensureCategories();
        config(['wasser.discovery.batch_size' => 2, 'wasser.discovery.candidate_buffer' => 1]);
        \Illuminate\Support\Facades\Cache::forget('discovery.query_cursor');
        $vet = fn ($name, $kind = 'manufacturer', $c = 0.9) => ['kind' => $kind, 'sells_own_water_treatment_systems' => $kind !== 'retailer', 'brand_name' => $name, 'country' => 'DE', 'confidence' => $c];

        // 1. a search job is queued and its vetted hits become candidates
        $this->artisan('wasser:discovery')->assertSuccessful();
        $search = \App\Models\CrawlJob::whereNull('crawl_source_id')->firstOrFail();
        $this->assertSame('discover-brands', $search->command[0]);
        $this->assertContains('--vet', $search->command);
        $claimed = $this->send([], 'c1', path: '/api/agent/jobs/claim')->json('job');
        $this->send(['status' => 'done', 'stats' => ['country' => 'DE', 'query' => 'q', 'brands' => [
            ['domain' => 'aquaone.example', 'url' => 'https://aquaone.example/', 'vet' => $vet('AquaOne')],
            ['domain' => 'purewell.example', 'url' => 'https://purewell.example/', 'vet' => $vet('PureWell', 'brand', 0.8)],
            ['domain' => 'shop.example', 'url' => 'https://shop.example/', 'vet' => $vet('Shop', 'retailer')],
        ]]], 'r1', path: '/api/agent/jobs/'.$claimed['id'].'/report')->assertOk();
        $this->assertSame(['aquaone.example' => 'candidate', 'purewell.example' => 'candidate', 'shop.example' => 'rejected'],
            \App\Models\CompanyCandidate::orderBy('domain')->pluck('status', 'domain')->all());

        // 2. the batch takes both companies: hidden brands, discover + contacts jobs
        $this->artisan('wasser:discovery')->assertSuccessful();
        $batch = \App\Models\DiscoveryBatch::firstOrFail();
        $aqua = \App\Models\CompanyCandidate::where('domain', 'aquaone.example')->firstOrFail();
        $this->assertSame('crawling', $aqua->status);
        $this->assertSame('pending', $aqua->brand->discovery_status);
        $this->get('/data/brands.json')->assertOk()->assertDontSee('AquaOne');
        $sites = $this->send([], 's1', path: '/api/agent/jobs/sites')->assertOk()->json('sites');
        $this->assertContains('AquaOne', array_column($sites, 'name'));

        // 3. agent reports: contacts, products, a filter page, the remaining queue
        $jobs = \App\Models\CrawlJob::where('crawl_source_id', $aqua->crawl_source_id)->orderBy('id')->get();
        $this->assertSame(['discover', 'contacts'], $jobs->map(fn ($j) => $j->command[0])->all());
        \App\Models\CrawlJob::whereKey($jobs->pluck('id'))->update(['status' => 'running']);
        $this->send(['status' => 'done', 'stats' => ['contacts' => [
            ['email' => 'vertrieb@aquaone.example', 'phone' => '+49301234567', 'kind' => 'sales', 'source_url' => 'https://aquaone.example/kontakt'],
            ['name' => 'Eva Muster', 'role' => 'Geschäftsführerin', 'email' => 'e.muster@aquaone.example', 'kind' => 'management'],
        ]]], 'r2', path: '/api/agent/jobs/'.$jobs[1]->id.'/report')->assertOk();
        $this->assertSame(2, $aqua->brand->contacts()->count());
        $this->assertSame('vertrieb@aquaone.example', $aqua->brand->fresh()->contact_email);

        $card = ['canonical_product_id' => 'aquaone:ro-7', 'schema_version' => '2',
            'identity' => ['brand' => ['value' => 'AquaOne'], 'model' => ['value' => 'RO 7']], 'taxonomy' => 'under_sink_ro',
            'image' => ['url' => 'https://aquaone.example/ro7.jpg'], 'sources' => ['manufacturer_url' => 'https://aquaone.example/p/ro-7'], 'commercial' => ['current_price' => ['value' => 399]]];
        $this->send($card, 'aquaone:ro-7')->assertCreated()->assertJson(['publication_status' => 'review']);
        $this->send(['brand' => 'AquaOne', 'name' => 'Ersatzfilter-Set RO 7', 'url' => 'https://aquaone.example/p/set-ro7',
            'price' => 49.9, 'lifetime_months' => 12, 'text' => 'Passend für AquaOne RO 7 und RO 9'], 'f1', path: '/api/imports/filters')
            ->assertOk()->assertJson(['matched_products' => 1]);
        $ro7 = Product::where('slug', 'aquaone-ro-7')->firstOrFail();
        $this->assertSame(['Ersatzfilter-Set RO 7'], $ro7->replacementFilters()->pluck('name')->all());

        $this->send(['status' => 'done', 'stats' => ['remaining' => 4]], 'r3', path: '/api/agent/jobs/'.$jobs[0]->id.'/report')->assertOk();
        $follow = \App\Models\CrawlJob::where('crawl_source_id', $aqua->crawl_source_id)->where('status', 'queued')->firstOrFail();
        $this->assertSame(['process-pending', '--domain', 'https://aquaone.example', '--limit', '10'], $follow->command);
        $follow->update(['status' => 'done', 'stats' => ['remaining' => 0]]);

        // 4. PureWell yields nothing → empty; batch stays open, AquaOne ready
        $pure = \App\Models\CompanyCandidate::where('domain', 'purewell.example')->firstOrFail();
        \App\Models\CrawlJob::where('crawl_source_id', $pure->crawl_source_id)->update(['status' => 'done']);
        $this->artisan('wasser:discovery')->assertSuccessful();
        $this->assertSame('ready', $aqua->fresh()->status);
        $this->assertSame(1, $aqua->fresh()->filters_count);
        $this->assertSame('empty', $pure->fresh()->status);
        $this->assertSame('crawling', $batch->fresh()->status);

        // 5. no more candidates and search exhausted → batch ready with what it has; approval publishes
        \Illuminate\Support\Facades\Cache::forever('discovery.query_cursor', 10000);
        $this->artisan('wasser:discovery')->assertSuccessful();
        $this->assertSame('ready', $batch->fresh()->status);
        $this->get('/products/aquaone-ro-7')->assertRedirect('/products')->assertStatus(302); // hidden company: no brand page
        $n = app(\App\Services\CompanyDiscovery::class)->approve($batch->fresh());
        $this->assertSame(1, $n);
        $this->assertSame('published', $ro7->fresh()->status);
        $this->assertNull($aqua->brand->fresh()->discovery_status);
        $this->get('/data/brands.json')->assertSee('AquaOne');
        $this->get('/products/aquaone-ro-7')->assertOk()->assertDontSee('vertrieb@aquaone.example')->assertDontSee('+49301234567');

        // a filter for a published system waits for confirmation; numeric SKU is accepted
        $this->send(['brand' => 'AquaOne', 'name' => 'Membran RO 7', 'url' => 'https://aquaone.example/p/membran', 'model_number' => 7001,
            'text' => 'Ersatzmembran für RO 7'], 'f2', path: '/api/imports/filters')->assertOk()->assertJson(['matched_products' => 0]);
        $offer = \App\Models\FilterOffer::where('name', 'Membran RO 7')->firstOrFail();
        $this->assertSame([$ro7->id], $offer->pending_product_ids);
        $this->assertSame('7001', $offer->model_number);
        $this->assertSame(1, $ro7->replacementFilters()->count());
        app(\App\Services\FilterMatcher::class)->confirmPending($offer);
        $this->assertSame(2, $ro7->replacementFilters()->count());

        // next tick opens batch 2
        $this->artisan('wasser:discovery')->assertSuccessful();
        $this->assertSame(2, \App\Models\DiscoveryBatch::max('number'));
    }

    public function test_unvetted_companies_are_checked_again(): void
    {
        $c = \App\Models\CompanyCandidate::create(['domain' => 'aquatwo.example', 'name' => 'aquatwo.example', 'status' => 'unvetted']);
        \App\Models\CompanyCandidate::whereKey($c->id)->update(['updated_at' => now()->subHours(25)]);
        $this->artisan('wasser:discovery')->assertSuccessful();
        $job = \App\Models\CrawlJob::whereNull('crawl_source_id')->firstOrFail();
        $this->assertSame(['vet-companies', '--domains', 'aquatwo.example'], $job->command);
        $job->update(['status' => 'running']);
        $this->send(['status' => 'done', 'stats' => ['brands' => [['domain' => 'aquatwo.example', 'revet' => true,
            'vet' => ['kind' => 'manufacturer', 'sells_own_water_treatment_systems' => true, 'brand_name' => 'AquaTwo', 'confidence' => 0.7, 'method' => 'rules']]]]],
            'v1', path: '/api/agent/jobs/'.$job->id.'/report')->assertOk();
        $c->refresh();
        $this->assertSame(['candidate', 'AquaTwo', 1], [$c->status, $c->name, $c->hits]);
    }

    public function test_batch_company_jobs_are_claimed_before_routine_crawls(): void
    {
        $old = \App\Models\CrawlSource::create(['name' => 'Old', 'kind' => 'domain', 'url' => 'https://old.example']);
        $new = \App\Models\CrawlSource::create(['name' => 'New', 'kind' => 'domain', 'url' => 'https://new.example']);
        \App\Models\CompanyCandidate::create(['domain' => 'new.example', 'name' => 'New', 'status' => 'crawling', 'crawl_source_id' => $new->id]);
        \App\Models\CrawlJob::create(['crawl_source_id' => $old->id, 'status' => 'queued', 'command' => ['discover', '--brand', 'Old']]);
        $batchJob = \App\Models\CrawlJob::create(['crawl_source_id' => $new->id, 'status' => 'queued', 'command' => ['discover', '--brand', 'New']]);
        $this->assertSame($batchJob->id, $this->send([], 'p1', path: '/api/agent/jobs/claim')->json('job.id'));
    }

    public function test_crawl_continues_while_contacts_job_waits_and_company_is_not_closed_early(): void
    {
        $brand = \App\Models\Brand::create(['name' => 'Alb', 'slug' => 'alb', 'website' => 'https://alb.example', 'discovery_status' => 'pending']);
        $source = \App\Models\CrawlSource::create(['brand_id' => $brand->id, 'name' => 'Alb', 'kind' => 'domain', 'url' => 'https://alb.example']);
        $batch = \App\Models\DiscoveryBatch::create(['number' => 1]);
        $company = \App\Models\CompanyCandidate::create(['domain' => 'alb.example', 'name' => 'Alb', 'status' => 'crawling',
            'discovery_batch_id' => $batch->id, 'brand_id' => $brand->id, 'crawl_source_id' => $source->id]);
        $discover = \App\Models\CrawlJob::create(['crawl_source_id' => $source->id, 'status' => 'running', 'command' => ['discover', '--brand', 'Alb']]);
        \App\Models\CrawlJob::create(['crawl_source_id' => $source->id, 'status' => 'queued', 'command' => ['contacts', '--domain', 'https://alb.example']]);

        $this->send(['status' => 'done', 'stats' => ['remaining' => 14]], 'a1', path: '/api/agent/jobs/'.$discover->id.'/report')->assertOk();
        $this->assertSame(1, \App\Models\CrawlJob::where('crawl_source_id', $source->id)->where('status', 'queued')
            ->get()->filter(fn ($j) => $j->command[0] === 'process-pending')->count());

        // even if every job is finished, a company with pages left is continued, not closed
        \App\Models\CrawlJob::where('crawl_source_id', $source->id)->update(['status' => 'done']);
        \App\Models\CrawlJob::where('crawl_source_id', $source->id)->orderByDesc('id')->first()->update(['stats' => ['remaining' => 4], 'command' => ['process-pending', '--domain', 'https://alb.example']]);
        $this->assertSame('crawling', app(\App\Services\CompanyDiscovery::class)->progress($company->fresh()));
    }

    public function test_parallel_workers_never_get_two_jobs_of_one_site(): void
    {
        $a = \App\Models\CrawlSource::create(['name' => 'A', 'kind' => 'domain', 'url' => 'https://a.example']);
        $b = \App\Models\CrawlSource::create(['name' => 'B', 'kind' => 'domain', 'url' => 'https://b.example']);
        \App\Models\CrawlJob::create(['crawl_source_id' => $a->id, 'status' => 'running', 'started_at' => now(), 'command' => ['discover', '--brand', 'A']]);
        \App\Models\CrawlJob::create(['crawl_source_id' => $a->id, 'status' => 'queued', 'command' => ['contacts', '--domain', 'https://a.example']]);
        $jobB = \App\Models\CrawlJob::create(['crawl_source_id' => $b->id, 'status' => 'queued', 'command' => ['discover', '--brand', 'B']]);
        $this->assertSame($jobB->id, $this->send([], 'pw1', path: '/api/agent/jobs/claim')->json('job.id'));
        $this->assertNull($this->send([], 'pw2', path: '/api/agent/jobs/claim')->json('job'));
        // a job hung for hours does not block its site forever
        \App\Models\CrawlJob::where('crawl_source_id', $a->id)->where('status', 'running')->update(['started_at' => now()->subHours(3)]);
        $this->assertNotNull($this->send([], 'pw3', path: '/api/agent/jobs/claim')->json('job'));
    }

    public function test_same_company_under_another_domain_is_not_a_new_candidate(): void
    {
        \App\Models\Brand::create(['name' => 'Krusta', 'slug' => 'krusta', 'website' => 'https://krusta.at']);
        $vet = ['kind' => 'manufacturer', 'sells_own_water_treatment_systems' => true, 'confidence' => 0.9, 'country' => 'DE'];
        app(\App\Services\CompanyDiscovery::class)->ingestCandidates([
            ['domain' => 'krusta-wasserfilter.de', 'vet' => $vet + ['brand_name' => 'KRUSTA GmbH']],
            ['domain' => 'newco.example', 'vet' => $vet + ['brand_name' => 'NewCo']],
            ['domain' => 'newco-shop.example', 'vet' => $vet + ['brand_name' => 'NewCo']],
        ], 'DE', 'de', 'q');
        $this->assertSame(['krusta-wasserfilter.de' => 'existing', 'newco-shop.example' => 'existing', 'newco.example' => 'candidate'],
            \App\Models\CompanyCandidate::orderBy('domain')->pluck('status', 'domain')->all());
    }

    public function test_twin_candidates_are_not_both_started(): void
    {
        $batch = \App\Models\DiscoveryBatch::create(['number' => 1]);
        $a = \App\Models\CompanyCandidate::create(['domain' => 'apic.example', 'name' => 'APIC', 'status' => 'candidate']);
        $b = \App\Models\CompanyCandidate::create(['domain' => 'apic-shop.example', 'name' => 'Apic GmbH', 'status' => 'candidate']);
        $service = app(\App\Services\CompanyDiscovery::class);
        $this->assertTrue($service->start($batch, $a));
        $this->assertFalse($service->start($batch, $b));
        $this->assertSame('existing', $b->fresh()->status);
    }

    public function test_late_card_reopens_empty_company_as_ready(): void
    {
        \App\Support\Taxonomy::ensureCategories();
        $brand = \App\Models\Brand::create(['name' => 'Hydro', 'slug' => 'hydro', 'website' => 'https://hydro.example', 'discovery_status' => 'pending']);
        $company = \App\Models\CompanyCandidate::create(['domain' => 'hydro.example', 'name' => 'Hydro', 'status' => 'empty', 'brand_id' => $brand->id]);
        \App\Models\Product::create(['brand_id' => $brand->id, 'name' => 'Hydro RO 5', 'brand_name' => 'Hydro', 'slug' => 'hydro-ro-5', 'image' => 'https://hydro.example/5.jpg',
            'source_url' => 'https://hydro.example/p/ro-5', 'category_id' => \App\Support\Taxonomy::categoryIdFor('under_sink_ro'), 'status' => \App\Models\Product::STATUS_REVIEW]);
        app(\App\Services\CompanyDiscovery::class)->productArrived($brand->id);
        $this->assertSame('ready', $company->fresh()->status);
        $this->assertSame(1, $company->fresh()->products_count);
    }

    public function test_refined_model_on_the_same_page_updates_the_card(): void
    {
        $importer = app(\App\Services\AgentProductImporter::class);
        $card = fn ($model, $url) => ['identity' => ['brand' => ['value' => 'riva'], 'model' => ['value' => $model], 'product_name' => ['value' => 'riva '.$model]],
            'sources' => ['manufacturer_url' => $url], 'taxonomy' => 'water_filtration'];
        [$first, $created] = $importer->import($card('Multi SLIM', 'https://www.riva.example/duschfilter-riva-multi-slim/'), 'review');
        $this->assertTrue($created);
        [$second, $created] = $importer->import($card('Multi SLIM Duschfilter', 'https://riva.example/duschfilter-riva-multi-slim?ref=1'), 'review');
        $this->assertFalse($created);
        $this->assertSame($first->id, $second->id);
        $this->assertSame(1, \App\Models\Product::count());
    }

    public function test_agent_profile_taxonomy_gets_a_category(): void
    {
        \App\Support\Taxonomy::ensureCategories();
        $card = ['identity' => ['brand' => ['value' => 'Apic'], 'model' => ['value' => 'Zetes 22L'], 'product_name' => ['value' => 'Adoucisseur Zetes 22L']],
            'sources' => ['manufacturer_url' => 'https://apic.example/zetes-22l'], 'taxonomy' => 'water_softener'];
        [$product] = app(\App\Services\AgentProductImporter::class)->import($card, 'review');
        $this->assertSame('water-softeners', $product->category?->slug);
    }

    public function test_query_identified_products_stay_separate(): void
    {
        $importer = app(\App\Services\AgentProductImporter::class);
        $card = fn ($model, $url) => ['identity' => ['brand' => ['value' => 'Aqua Global'], 'model' => ['value' => $model], 'product_name' => ['value' => $model]],
            'sources' => ['manufacturer_url' => $url], 'taxonomy' => 'water_filtration'];
        $importer->import($card('AG 1189', 'https://aqua-global.example/?mode=artikel&detailid=1189&wg_id=1098'), 'review');
        [, $created] = $importer->import($card('AG 1457', 'https://aqua-global.example/?mode=artikel&detailid=1457&wg_id=1098'), 'review');
        $this->assertTrue($created);
        [, $created] = $importer->import($card('AG 1457 Plus', 'https://aqua-global.example/?wg_id=1098&detailid=1457&mode=artikel&variant=3&utm_source=x'), 'review');
        $this->assertFalse($created);
        $this->assertSame(2, \App\Models\Product::count());
        $this->assertSame('', \App\Services\AgentProductImporter::urlKey('https://www.aqua-global.example/'));
    }

    public function test_non_european_candidates_are_rejected(): void
    {
        $vet = ['kind' => 'manufacturer', 'sells_own_water_treatment_systems' => true, 'confidence' => 0.9];
        app(\App\Services\CompanyDiscovery::class)->ingestCandidates([
            ['domain' => 'agua-example.mx', 'vet' => $vet + ['brand_name' => 'Agua MX', 'country' => 'MX']],
            ['domain' => 'xjyco.com', 'vet' => $vet + ['brand_name' => 'XJY', 'country' => 'CN']],
            ['domain' => 'eau-example.fr', 'vet' => $vet + ['brand_name' => 'Eau', 'country' => 'FR']],
        ], 'ALL', 'fr', 'q');
        $this->assertSame(['agua-example.mx' => 'rejected', 'eau-example.fr' => 'candidate', 'xjyco.com' => 'rejected'],
            \App\Models\CompanyCandidate::orderBy('domain')->pluck('status', 'domain')->all());
    }

    public function test_recheck_renames_and_drops_non_european_candidates(): void
    {
        \App\Models\CompanyCandidate::create(['domain' => 'xjyco.com', 'name' => 'El mejor fabricante de China', 'status' => 'candidate', 'country' => 'CN']);
        \App\Models\CompanyCandidate::create(['domain' => 'addolcitori-northstar.it', 'name' => 'Home', 'status' => 'candidate', 'country' => 'IT']);
        $this->artisan('wasser:discovery', ['--recheck' => true])->assertSuccessful();
        $this->assertSame('rejected', \App\Models\CompanyCandidate::where('domain', 'xjyco.com')->value('status'));
        $this->assertSame('Addolcitori Northstar', \App\Models\CompanyCandidate::where('domain', 'addolcitori-northstar.it')->value('name'));
        $this->assertTrue(\App\Services\CompanyDiscovery::european('amilo.earth', 'FR'));
        $this->assertTrue(\App\Services\CompanyDiscovery::european('aqua.online'));
        $this->assertFalse(\App\Services\CompanyDiscovery::european('osmosisinversa.com.mx'));
    }

    public function test_recheck_rename_updates_queued_jobs(): void
    {
        $brand = \App\Models\Brand::create(['name' => 'Home', 'slug' => 'home-x', 'discovery_status' => 'pending']);
        $source = \App\Models\CrawlSource::create(['name' => 'Home (Partie 2)', 'brand_id' => $brand->id, 'kind' => 'domain', 'url' => 'https://depursistemitalia.it']);
        $job = \App\Models\CrawlJob::create(['crawl_source_id' => $source->id, 'status' => 'queued', 'command' => ['discover', '--brand', 'Home', '--domain', 'https://depursistemitalia.it']]);
        \App\Models\CompanyCandidate::create(['domain' => 'depursistemitalia.it', 'name' => 'Home', 'status' => 'crawling', 'country' => 'IT',
            'brand_id' => $brand->id, 'crawl_source_id' => $source->id]);
        app(\App\Services\CompanyDiscovery::class)->recheckCandidates();
        $this->assertSame(['discover', '--brand', 'Depursistemitalia', '--domain', 'https://depursistemitalia.it'], $job->fresh()->command);
        $this->assertSame('Depursistemitalia (Partie 2)', $source->fresh()->name);
        $this->assertSame('Depursistemitalia', $brand->fresh()->name);
    }

    public function test_only_real_systems_pass_the_publish_gate(): void
    {
        \App\Support\Taxonomy::ensureCategories();
        $brand = \App\Models\Brand::create(['name' => 'Gatex', 'slug' => 'gatex', 'website' => 'https://gatex.example', 'discovery_status' => 'pending']);
        $company = \App\Models\CompanyCandidate::create(['domain' => 'gatex.example', 'name' => 'Gatex', 'status' => 'ready', 'brand_id' => $brand->id]);
        $cat = \App\Support\Taxonomy::categoryIdFor('under_sink_ro');
        $i = 0;
        $make = function (string $name, array $o = []) use ($brand, $cat, &$i) {
            $i++;

            return Product::create($o + ['brand_id' => $brand->id, 'brand_name' => 'Gatex', 'name' => $name, 'slug' => 'gatex-'.$i, 'category_id' => $cat,
                'image' => "https://gatex.example/{$i}.jpg", 'source_url' => "https://gatex.example/p/{$i}", 'status' => 'review']);
        };
        $good = [$make('Gatex RO 5'), $make('Umkehrosmoseanlage Compact mit Ersatzfilter'), $make('VSlim 4'), $make('VSlim 4+'), $make('Osmoseur Fontaine 3 en 1 robinet inclus'), $make('Filtre robinet Serenity'), $make('Filtre pour douche Zen'), $make('Kit osmoseur Luxis 600')];
        $held = [
            [$make('Ersatzfilter Set RO 5'), 'Ersatzteil oder Zubehör'], [$make('Cartuccia carbone 10"'), 'Ersatzteil oder Zubehör'],
            [$make('Kit de filtres pour osmoseur OJA 400'), 'Ersatzteil oder Zubehör'], [$make('Pompe booster 24V'), 'Ersatzteil oder Zubehör'],
            [$make('Filtre à charbon pour osmoseur Neo'), 'Ersatzteil oder Zubehör'], [$make('Robinet 3 voies inox'), 'Ersatzteil oder Zubehör'],
            [$make('Filtre CTO pour Neo 400'), 'Ersatzteil oder Zubehör'], [$make('Réservoir 12 L'), 'Ersatzteil oder Zubehör'],
            [$make('Produkt wie beschrieben, einwandfreier zustand'), 'Kundenbewertung statt Name'],
            [$make('Installazione addolcitore a Milano'), 'Dienstleistung, Einbau oder Seitenbereich'],
            [$make('RO 9', ['image' => null]), 'kein Foto'], [$make('RO 10', ['source_url' => 'https://gatex.example/']), 'keine Herstellerseite'],
            [$make('RO 11', ['category_id' => null]), 'keine Kategorie'],
        ];
        $gate = app(\App\Services\PublishGate::class);
        foreach ($good as $p) {
            $this->assertSame([], $gate->reasons($p), $p->name);
        }
        foreach ($held as [$p, $reason]) {
            $this->assertSame([$reason], $gate->reasons($p), $p->name);
        }
        $twin = $make('Gatex RO-5');
        $this->assertSame(8, app(\App\Services\CompanyDiscovery::class)->approveCompany($company));
        $this->assertSame('review', $twin->fresh()->status); // "RO-5" is "RO 5"
        $this->assertSame(14, Product::where('brand_id', $brand->id)->where('status', 'review')->count());

        // a company with nothing but held cards stays hidden
        $junk = \App\Models\Brand::create(['name' => 'Junkex', 'slug' => 'junkex', 'discovery_status' => 'pending']);
        $c = \App\Models\CompanyCandidate::create(['domain' => 'junkex.example', 'name' => 'Junkex', 'status' => 'ready', 'brand_id' => $junk->id]);
        $make('Montage bei Kunden', ['brand_id' => $junk->id, 'brand_name' => 'Junkex']);
        $this->assertSame(0, app(\App\Services\CompanyDiscovery::class)->approveCompany($c));
        $this->assertSame('pending', $junk->fresh()->discovery_status);
        app(\App\Services\CompanyDiscovery::class)->refreshCounts($c);
        $this->assertSame(0, $c->fresh()->products_count);
    }

    public function test_large_price_changes_wait_for_review(): void
    {
        $importer = app(\App\Services\AgentProductImporter::class);
        $card = fn ($price, $cur = 'EUR') => ['identity' => ['brand' => ['value' => 'Pricex'], 'model' => ['value' => 'Flat']],
            'commercial' => ['current_price' => ['value' => $price], 'currency' => ['value' => $cur]]];
        [$p] = $importer->import($card(1928.1), 'published');
        $importer->import($card(1999), 'review');
        $this->assertSame(1999.0, $p->fresh()->price);
        foreach ([[19990, 'EUR'], [999, 'EUR'], [1999, 'CHF']] as [$price, $cur]) {
            $importer->import($card($price, $cur), 'review');
            $this->assertSame([1999.0, 'EUR'], [$p->fresh()->price, $p->fresh()->currency]);
            $this->assertNotNull($importer->lastDraft);
        }
    }

    public function test_search_goes_on_while_companies_stay_unvetted(): void
    {
        $c = \App\Models\CompanyCandidate::create(['domain' => 'cloudy.example', 'name' => 'cloudy.example', 'status' => 'unvetted']);
        \App\Models\CompanyCandidate::whereKey($c->id)->update(['updated_at' => now()->subHours(3)]);
        $this->artisan('wasser:discovery')->assertSuccessful();
        $this->assertSame('discover-brands', \App\Models\CrawlJob::whereNull('crawl_source_id')->firstOrFail()->command[0]);
    }

    public function test_manufacturer_documents_are_stored_next_to_the_card_and_shown(): void
    {
        $this->send($this->card(), 'acme:ro-500:docs')->assertCreated();
        $product = Product::where('slug', 'acme-water-ro-500')->firstOrFail();
        $product->update(['specs' => ['weight_kg' => '9 kg']]);

        $this->artisan('wasser:documents')->assertSuccessful();
        $this->assertSame(0, \App\Models\CrawlJob::count());  // off until switched on
        config(['wasser.documents_enabled' => true]);
        $this->artisan('wasser:documents')->assertSuccessful();
        $this->artisan('wasser:documents')->assertSuccessful();
        $jobs = \App\Models\CrawlJob::all()->filter(fn ($j) => $j->command[0] === 'documents');
        $this->assertCount(1, $jobs);  // one job at a time
        $targets = $this->send(['limit' => 5], 'dt1', path: '/api/agent/jobs/documents')->assertOk()->json('targets');
        $this->assertSame([$product->id], array_column($targets, 'id'));
        $product->update(['status' => Product::STATUS_PUBLISHED]);
        $this->assertSame([], $this->send([], 'dt0', path: '/api/agent/jobs/documents')->json('targets'));  // public: only by name
        $this->assertCount(1, $this->send(['slug' => $product->slug], 'dt01', path: '/api/agent/jobs/documents')->json('targets'));

        $documents = [['url' => 'https://acme.example/files/ro-500-datenblatt.pdf', 'title' => 'Datenblatt RO 500 <b>', 'type' => 'datasheet',
            'language' => 'de', 'pages' => 2, 'facts' => [
                ['field' => 'pressure', 'value' => '2–8 bar', 'quote' => 'Betriebsdruck 2 - 8 bar'],
                ['field' => 'weight', 'value' => '12,5 kg', 'quote' => 'Gewicht 12,5 kg'],
                ['field' => 'filter_change', 'value' => '6 Monate', 'quote' => 'alle 6 Monate'],
            ]]];
        $this->send(['product_id' => $product->id, 'documents' => $documents, 'error' => null], 'dd1', path: '/api/imports/documents')
            ->assertOk()->assertJson(['action' => 'updated']);
        $html = $this->get('/products/acme-water-ro-500')->assertOk()->getContent();
        $this->assertStringContainsString('Dokumente des Herstellers', $html);
        $this->assertStringContainsString('href="https://acme.example/files/ro-500-datenblatt.pdf"', $html);
        $this->assertStringContainsString('2–8 bar', $html);
        $this->assertStringNotContainsString('12,5 kg', $html);  // the card has its own weight
        $this->assertStringNotContainsString('RO 500 <b>', $html);
        $this->assertStringContainsString('6 months', $this->get('/en/products/acme-water-ro-500')->assertOk()->getContent());

        // checked products are not offered again; a page that did not answer keeps its documents
        $this->assertSame([], $this->send([], 'dt2', path: '/api/agent/jobs/documents')->json('targets'));
        $this->send(['product_id' => $product->id, 'documents' => [], 'error' => 'ReadTimeout'], 'dd2', path: '/api/imports/documents')->assertOk();
        $this->assertCount(1, $product->fresh()->documents);
        $this->send(['product_id' => $product->id, 'documents' => [['url' => 'javascript:alert(1)', 'type' => 'manual']]], 'dd3', path: '/api/imports/documents')->assertStatus(422);
        $this->send([], 'dt3', 'wrong', path: '/api/agent/jobs/documents')->assertUnauthorized();
    }

    public function test_national_site_of_a_known_brand_is_no_new_company(): void
    {
        \App\Models\Brand::create(['name' => 'Ecowater Systems', 'slug' => 'ecowater-systems', 'website' => 'https://www.ecowater-systems.it']);
        $vet = ['kind' => 'manufacturer', 'sells_own_water_treatment_systems' => true, 'brand_name' => 'Ecowater', 'country' => 'BE', 'confidence' => 0.8];
        app(\App\Services\CompanyDiscovery::class)->ingestCandidates([
            ['domain' => 'ecowater.be', 'vet' => $vet], ['domain' => 'aquanord.be', 'vet' => ['brand_name' => 'Aquanord'] + $vet]], 'BE', 'nl', 'q');
        $this->assertSame(['aquanord.be' => 'candidate', 'ecowater.be' => 'existing'], \App\Models\CompanyCandidate::orderBy('domain')->pluck('status', 'domain')->all());
    }
}
