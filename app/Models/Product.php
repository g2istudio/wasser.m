<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphOne;

class Product extends Model
{
    public const STATUS_PUBLISHED = 'published';
    public const STATUS_REVIEW = 'review';

    // set in the brand portal
    public const STATUS_DRAFT = 'draft';         // the brand is still working on it
    public const STATUS_SUBMITTED = 'submitted'; // waits for the admin
    public const STATUS_WITHDRAWN = 'withdrawn'; // was public, taken down by the brand

    public const STATUS_LABELS = [
        self::STATUS_PUBLISHED => 'Veröffentlicht',
        self::STATUS_REVIEW => 'In Prüfung',
        self::STATUS_SUBMITTED => 'Von der Marke eingereicht',
        self::STATUS_DRAFT => 'Entwurf der Marke',
        self::STATUS_WITHDRAWN => 'Von der Marke zurückgezogen',
    ];

    public const CURRENCIES = ['EUR', 'CHF', 'GBP', 'USD', 'PLN', 'CZK', 'SEK', 'DKK', 'NOK', 'HUF', 'RON', 'BGN'];

    protected $guarded = ['id'];

    /** English description, unless the German one has changed since it was translated. */
    public function englishSummary(): ?string
    {
        return $this->summary_en && $this->summary_en_of === md5((string) $this->summary) ? $this->summary_en : null;
    }

    protected function casts(): array
    {
        return [
            'specs' => 'array',
            'extra' => 'array',
            'brand_fields' => 'array',
            'documents' => 'array',
            'care' => 'array',
            'documents_checked_at' => 'datetime',
            'missing_fields' => 'array',
            'missing_na' => 'array',
            'sources_checked_at' => 'datetime',
            'featured' => 'boolean',
            'needs_check' => 'boolean',
            'price' => 'float',
            'rating' => 'float',
        ];
    }

    /** Columns behind each field a brand can maintain (App\Services\BrandCatalog). */
    private const BRAND_COLUMNS = ['category' => ['category_id', 'category_label'], 'price' => ['price', 'currency']];

    /**
     * Import data without the fields the brand maintains itself.
     * Keys of `extra` that belong to the brand keep their current value.
     */
    public function withoutBrandFields(array $attributes): array
    {
        $fields = $this->brand_fields ?? [];
        foreach ($fields as $field) {
            foreach (self::BRAND_COLUMNS[$field] ?? [$field] as $column) {
                unset($attributes[$column]);
            }
        }
        if ($fields && isset($attributes['extra'])) {
            foreach (['price_excl_vat', 'brand_certificates', 'created_by'] as $key) {
                if (array_key_exists($key, $this->extra ?? []) && ($key !== 'price_excl_vat' || in_array('price', $fields, true))) {
                    $attributes['extra'][$key] = $this->extra[$key];
                }
            }
        }

        return $attributes;
    }

    /** The brand rewrote what the migrated page shows as fixed text: render the page from the database instead. */
    public function hasBrandContent(): bool
    {
        return (bool) array_intersect($this->brand_fields ?? [], ['name', 'summary', 'category', 'image', 'specs', 'source_url']);
    }

    /**
     * The database knows more than the migrated page shows as fixed text: specs or a description were added or corrected
     * after the migration. Values are compared as text, so a page that already shows everything stays as it is.
     */
    public function outgrewPage(string $html): bool
    {
        $plain = fn (string $t) => mb_strtolower(preg_replace('/[\s\x{00a0}]+/u', '', html_entity_decode(strip_tags($t), ENT_QUOTES | ENT_HTML5, 'UTF-8')));
        $page = $plain(preg_replace('#<(script|style)\b.*?</\1>#is', '', $html));
        if ($this->summary && ! str_contains($page, $plain($this->summary)) && ! preg_match('/Herstellerdaten|Technikdaten des Herstellers/u', $this->summary)) {
            return true;
        }
        // the button to the manufacturer was corrected or removed
        if (preg_match_all('#<a class="btn[^"]*" href="(https?://[^"]+)"#', $html, $m)
            && ! in_array((string) $this->source_url, array_map(fn ($u) => html_entity_decode($u, ENT_QUOTES | ENT_HTML5, 'UTF-8'), $m[1]), true)) {
            return true;
        }
        foreach ($this->specs ?? [] as $value) {
            $text = \App\Support\SpecLabels::value($value);
            if ($text === null || is_bool($value)) {
                continue;  // "Ja" is on every page and proves nothing
            }
            if (! str_contains($page, $plain((string) $value)) && ! str_contains($page, $plain($text))) {
                return true;
            }
        }

        return false;
    }

    public function brand(): BelongsTo
    {
        return $this->belongsTo(Brand::class);
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function reviews(): HasMany
    {
        return $this->hasMany(Review::class);
    }

    /** Average and number of the published reviews with stars; opinions without stars do not count. */
    public function refreshRating(): void
    {
        $stars = $this->reviews()->approved()->whereNotNull('rating');
        $count = $stars->count();
        // not an edit of the card: neither its date nor the price and data checks are touched
        static::withoutTimestamps(fn () => $this->forceFill(['rating' => $count ? round((float) $stars->avg('rating'), 2) : null, 'reviews_count' => $count])->saveQuietly());
        static::flushCatalogCache();
    }

    public function replacementFilters(): HasMany
    {
        return $this->hasMany(ReplacementFilter::class)->where('kind', ReplacementFilter::KIND_FILTER)->where('visible', true)
            ->orderBy('sort')->orderBy('id');
    }

    public function spareParts(): HasMany
    {
        return $this->hasMany(ReplacementFilter::class)->where('kind', ReplacementFilter::KIND_PART)->where('visible', true)
            ->orderBy('sort')->orderBy('id');
    }

    /** Filters and parts, hidden rows included. */
    public function careItems(): HasMany
    {
        return $this->hasMany(ReplacementFilter::class)->orderBy('sort')->orderBy('id');
    }

    public function priceHistory(): HasMany
    {
        return $this->hasMany(PriceHistory::class)->orderBy('recorded_at');
    }

    public function drafts(): HasMany
    {
        return $this->hasMany(ProductDraft::class);
    }

    /** "1.062 CHF", "299 €", "499,90 €": the amount in this product's own currency, cents only when there are any. */
    public function money(float|int|string|null $amount, ?int $decimals = null): string
    {
        $decimals ??= fmod(round((float) $amount, 2), 1) == 0 ? 0 : 2;

        return number_format((float) $amount, $decimals, ',', '.').' '.self::currencySymbol($this->currency);
    }

    public static function currencySymbol(?string $currency): string
    {
        $code = strtoupper(trim((string) $currency));

        return $code === '' || $code === 'EUR' ? '€' : (['GBP' => '£', 'USD' => '$'][$code] ?? $code);
    }

    public function tco(array $assumptions = []): ?array
    {
        return \App\Support\Tco::for($this, $assumptions);
    }

    public function page(): MorphOne
    {
        return $this->morphOne(Page::class, 'pageable');
    }

    public function scopePublished(Builder $q): Builder
    {
        return $q->where('status', self::STATUS_PUBLISHED);
    }

    /** Published and not waiting for the admin: what we recommend, pair up and list for search engines. */
    public function scopeConfirmed(Builder $q): Builder
    {
        return $q->published()->where('needs_check', false);
    }

    public function fullName(): string
    {
        return str_starts_with(mb_strtolower($this->name), mb_strtolower($this->brand_name))
            ? $this->name
            : trim($this->brand_name.' '.$this->name);
    }

    /**
     * Certificates with their source: curated entries (extra.certificates),
     * agent findings (extra.agent_card.certifications) and standards named in the specs.
     *
     * @return list<array{name:string, issuer:?string, url:?string, origin:string}>
     */
    public function certificates(): array
    {
        $out = [];
        foreach ($this->extra['certificates'] ?? [] as $c) {
            if (! empty($c['name'])) {
                $out[] = ['name' => $c['name'], 'issuer' => $c['issuer'] ?? null, 'url' => $c['url'] ?? null, 'origin' => 'curated'];
            }
        }
        foreach ($this->extra['brand_certificates'] ?? [] as $c) {
            if (! empty($c['name'])) {
                $out[] = ['name' => $c['name'], 'issuer' => $c['issuer'] ?? null, 'url' => $c['url'] ?? null, 'origin' => 'manufacturer'];
            }
        }
        foreach ($this->extra['agent_card']['certifications'] ?? [] as $c) {
            if (($c['status'] ?? '') !== 'not_found' && ! empty($c['name'] ?? $c['standard'] ?? null)) {
                $out[] = ['name' => $c['name'] ?? $c['standard'], 'issuer' => $c['issuer'] ?? $c['organization'] ?? null, 'url' => $c['url'] ?? $c['source_url'] ?? null, 'origin' => 'agent'];
            }
        }
        $text = '';
        foreach ($this->specs ?? [] as $k => $v) {
            if (is_string($v) && preg_match('/zertifi|certif/i', (string) $k)) {
                $text .= ' '.$v;
            }
        }
        if (preg_match_all('/NSF\/ANSI\s*((?:\d+)(?:\s*(?:,|und|and|&)\s*\d+)*)/i', $text, $m)) {
            foreach ($m[1] as $nums) {
                foreach (preg_split('/\s*(?:,|und|and|&)\s*/', $nums) as $n) {
                    $out[] = ['name' => 'NSF/ANSI '.trim($n), 'issuer' => null, 'url' => $this->source_url, 'origin' => 'manufacturer'];
                }
            }
        }
        foreach (['DVGW', 'TÜV', 'WQA', 'SGS', 'KTW', 'W 270', 'LGA', 'IAPMO'] as $std) {
            if (stripos($text, $std) !== false) {
                $out[] = ['name' => $std, 'issuer' => null, 'url' => $this->source_url, 'origin' => 'manufacturer'];
            }
        }

        return array_values(collect($out)->unique(fn ($c) => mb_strtolower($c['name']))->all());
    }

    /** @return list<array{parameter:string, result:string, lab:?string, date:?string, url:?string}> */
    public function labResults(): array
    {
        return array_values(array_filter($this->extra['lab_results'] ?? [], fn ($r) => ! empty($r['parameter']) && ! empty($r['result'])));
    }

    public const PHOTO_PLACEHOLDER = 'assets/img/photo-coming.svg';

    /** The product photo; a brand logo standing in for it (old cards) shows the neutral "Foto folgt" picture. */
    public function photo(): string
    {
        $image = (string) $this->image;
        if ($image === '' || preg_match('#(^|/)assets/brands/#', $image)) {
            return self::PHOTO_PLACEHOLDER;
        }

        return $image;
    }

    public function imageUrl(): ?string
    {
        return asset_url($this->photo());
    }

    public function url(): string
    {
        return url('products/'.$this->slug);
    }

    /** Same shape as the legacy data/products.json, which assets/app.js reads. */
    public function toLegacyArray(): array
    {
        return array_filter(array_merge(\Illuminate\Support\Arr::except($this->extra ?? [], 'link_import'), [
            'id' => $this->legacy_id ?: $this->slug,
            'slug' => $this->slug,
            'brand' => $this->brand_name,
            'brandSlug' => $this->brand?->slug,
            'name' => $this->name,
            'category' => $this->category_label,
            'price' => $this->price,
            'currency' => $this->currency,
            'rating' => $this->rating,
            'reviews' => $this->reviews_count,
            'image' => $this->photo(),
            'featured' => $this->featured ?: null,
            'summary' => $this->summary,
            'specs' => $this->specs,
            'compare_card' => isset($this->extra['compare_card']) ? $this->baseCompareCard() : null,
            'source' => $this->needs_check ? null : $this->source_url,
        ]), fn ($v) => $v !== null);
    }

    /**
     * Card used by assets/app.js for search, catalog filters and comparison.
     * Imported products keep their curated card; new ones get one derived from the data.
     */
    public function compareCard(): array
    {
        $card = $this->baseCompareCard();
        unset($card['rating'], $card['reviews']);
        if ($this->reviews_count) {  // product cards show it under the name
            $card += ['rating' => $this->rating, 'reviews' => $this->reviews_count];
        }
        if ($tco = $this->tco()) {
            $card['tco'] = $tco;
        }
        if (isset($this->extra['link_import'])) {  // read from a shop page: its reduction claims fill the filtration rows
            if ($this->price && ($this->extra['link_import']['price_from'] ?? false)) {
                $card['price'] = 'ab '.$card['price'];
            }
            foreach (['pfas' => 'pfas', 'viruses' => 'viruses', 'bacteria' => 'bacteria', 'nitrate' => 'nitrates', 'lead' => 'lead', 'arsenic' => 'arsenic', 'microplastics' => 'micro'] as $key => $row) {
                $card[$row] = $this->care['removes'][$key] ?? (in_array($key, $this->care['removes_named'] ?? [], true) ? '✓' : $card[$row]);
            }
        }
        if ($this->needs_check) {
            $card['unverified'] = true;
        }
        if (\App\Support\VerifiedBrands::has($this->brand_id)) {
            $card['brand_verified'] = true;
        }

        return $card;
    }

    private function baseCompareCard(): array
    {
        if ($card = $this->extra['compare_card'] ?? null) {
            if ($this->price !== null) {  // the stored card was written at migration; the database price is current
                $card['price'] = \App\Support\LivePrices::label($this);
                $card['priceValue'] = $this->price;
            }
            if ($this->category) {
                $card['subcat'] = $card['cat'] ?? null;
                $card['cat'] = $this->category->name_en;
                $card['cat_de'] = $this->category->name_de;
            }
            $spec = array_filter($this->specCard(), fn ($v) => $v !== '—');
            // the card was written at migration: gaps are filled from the specs, a corrected technology replaces the old one
            foreach ($spec as $key => $value) {
                $old = (string) ($card[$key] ?? '');
                if (\App\Support\SpecLabels::value($old) === null
                    || $key === 'stages' && is_numeric($value)  // the page shows the same number
                    || $key === 'flow' && ! preg_match('/\/|gpd|gpm|lpm|\bpro\b|\bper\b/i', $old)  // "bis 99 %", "1.900 Liter"
                    || $key === 'membrane' && preg_match('/osmos|\bRO\b/iu', $old) && ! preg_match('/osmos|\bRO\b/iu', $value)) {
                    $card[$key] = $value;
                }
            }
            $card += $this->specCard();  // rows an old card lacks altogether
            foreach ($card as $key => $value) {
                if (is_string($value) && $value !== '' && \App\Support\SpecLabels::value($value) === null) {
                    $card[$key] = '—';  // one sign for "no data" ("Not published")
                }
            }
            if ($this->hasBrandContent()) {
                $card = array_merge($card, ['name' => $this->name, 'image' => ltrim($this->photo(), '/')],
                    in_array('specs', $this->brand_fields, true) ? $spec : []);
            }

            return $card;
        }

        return array_merge([
            'id' => $this->slug,
            'brand' => $this->brand_name,
            'name' => $this->name,
            'cat' => $this->category?->name_en ?? $this->category_label ?? '—',
            'cat_de' => $this->category?->name_de,
            'price' => $this->price ? $this->money($this->price).(($this->extra['price_excl_vat'] ?? false) ? ' zzgl. MwSt.' : '') : '—',
            'priceValue' => $this->price,
            'features' => [],
            'image' => preg_match('#^https?://#', $this->photo()) ? $this->photo() : ltrim($this->photo(), '/'),
            'url' => 'products/'.$this->slug,
            'country' => $this->brand?->country ?? '—',
            'maint' => '—', 'liter' => '—', 'pfas' => '—', 'viruses' => '—', 'bacteria' => '—',
            'nitrates' => '—', 'lead' => '—', 'arsenic' => '—', 'micro' => '—',
        ], array_filter($this->specCard(), fn ($v, $k) => $k !== 'country' || ($v !== '—' && ! $this->brand?->country), ARRAY_FILTER_USE_BOTH));
    }

    /** Comparison values read from the specs; machine keys first, then the German labels of old cards and of the portal. */
    private function specCard(): array
    {
        $specs = $this->specs ?? [];
        $pick = fn (array $keys, string $not = '') => collect($keys)->map(fn ($k) => \App\Support\SpecLabels::value($specs[$k] ?? null))
            ->first(fn ($v) => $v !== null && ($not === '' || ! preg_match($not, $v))) ?? '—';
        $size = $pick(['dimensions_cm', 'dimensions', 'dimensions_raw', 'Abmessungen', 'Maße', 'Abmessungen (B × T × H)', 'Maße (B × T × H)']);
        if ($size === '—') {
            $sides = array_map(fn ($keys) => $pick($keys), [['width_mm', 'Breite'], ['depth_mm', 'Tiefe'], ['height_mm', 'Höhe']]);
            $size = in_array('—', $sides, true) ? '—' : implode(' × ', array_map(fn ($v) => is_numeric($v) ? $v.' mm' : $v, $sides));
        }

        return [
            // "Leistung" = "3 Filterstufen" on old cards is no flow
            'flow' => $pick(['rated_capacity_gpd', 'membrane_gpd', 'dispensing_flow_lpm', 'flow_l_min', 'membrane_capacity_gpd', 'RO-Leistung', 'Nennleistung',
                'Membranleistung', 'Durchfluss', 'Leistung'], '/stufe|\bk?W\b|watt|^\D*$/iu'),
            'membrane' => $pick(['membrane_type', 'technology', 'Technologie', 'Membran', 'Filtration']),
            'stages' => $pick(['advertised_stage_count', 'filtration_stages', 'Filterstufen', 'Stufen']),
            'installation' => $pick(['installation_type', 'installation', 'Installation', 'Montage', 'Bauart']),
            'dimensions' => $size,
            'remin' => $pick(['remineralization', 'Remineralisierung', 'Mineralisierung']),
            'tds' => $pick(['tds_reduction_percent', 'TDS-Reduktion']),
            'noise' => $pick(['noise_db', 'Geräuschpegel', 'Lautstärke', 'Geräusch']),
            'power' => $pick(['max_power_w', 'maximum_power_w', 'power_consumption_w', 'Max. Leistungsaufnahme', 'Stromverbrauch', 'Leistungsaufnahme',
                ...(preg_match('/\bk?W\b|watt/i', (string) (is_scalar($specs['Leistung'] ?? null) ? $specs['Leistung'] : '')) ? ['Leistung'] : [])]),
            'warranty' => $pick(['warranty_years', 'warranty', 'Garantie']),
            'country' => $pick(['Herkunft', 'Herkunftsland']),
        ];
    }

    protected static function booted(): void
    {
        static::saved(function (Product $p) {
            static::flushCatalogCache();
            \App\Support\MissingData::refresh($p);
            // Price history: first known price and every change.
            if ($p->price !== null && ($p->wasRecentlyCreated || $p->wasChanged('price'))) {
                $p->priceHistory()->create(['price' => $p->price, 'currency' => $p->currency ?: 'EUR', 'source' => app()->runningInConsole() ? 'import' : (request()->is('api/*') ? 'agent' : (auth()->user()?->is_admin === false ? 'brand' : 'admin')), 'recorded_at' => now()]);
            }
        });
        static::deleted(function (Product $p) {
            static::flushCatalogCache();
            // keep the batch counters right after cleaning up cards
            foreach (CompanyCandidate::where('brand_id', $p->brand_id)->whereNotNull('brand_id')->get() as $company) {
                app(\App\Services\CompanyDiscovery::class)->refreshCounts($company);
            }
        });
    }

    public static function flushCatalogCache(): void
    {
        \Illuminate\Support\Facades\Cache::forget('catalog.js.v2');
        \Illuminate\Support\Facades\Cache::forget('catalog.version');
        \Illuminate\Support\Facades\Cache::forget('catalog.grid.de');
        \Illuminate\Support\Facades\Cache::forget('catalog.grid.en');
        \Illuminate\Support\Facades\Cache::forget('catalog.search-index');
        \App\Support\FilterCatalog::flush();
    }
}
