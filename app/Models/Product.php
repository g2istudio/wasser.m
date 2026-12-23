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

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'specs' => 'array',
            'extra' => 'array',
            'documents' => 'array',
            'documents_checked_at' => 'datetime',
            'featured' => 'boolean',
            'price' => 'float',
            'rating' => 'float',
        ];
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

    public function replacementFilters(): HasMany
    {
        return $this->hasMany(ReplacementFilter::class);
    }

    public function priceHistory(): HasMany
    {
        return $this->hasMany(PriceHistory::class)->orderBy('recorded_at');
    }

    public function drafts(): HasMany
    {
        return $this->hasMany(ProductDraft::class);
    }

    /** "1.062 CHF", "299 €": the amount in this product's own currency. */
    public function money(float|int|string|null $amount, int $decimals = 0): string
    {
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
        return array_filter(array_merge($this->extra ?? [], [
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
            'source' => $this->source_url,
        ]), fn ($v) => $v !== null);
    }

    /**
     * Card used by assets/app.js for search, catalog filters and comparison.
     * Imported products keep their curated card; new ones get one derived from the data.
     */
    public function compareCard(): array
    {
        $card = $this->baseCompareCard();
        if ($tco = $this->tco()) {
            $card['tco'] = $tco;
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

            return $card;
        }
        $specs = $this->specs ?? [];
        $pick = fn (array $keys) => collect($keys)->map(fn ($k) => $specs[$k] ?? null)->first(fn ($v) => $v !== null && $v !== '') ?? '—';

        return [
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
            'flow' => $pick(['rated_capacity_gpd', 'membrane_gpd', 'dispensing_flow_lpm', 'flow_l_min']),
            'membrane' => $pick(['membrane_type', 'technology']),
            'stages' => (string) $pick(['advertised_stage_count', 'filtration_stages']),
            'installation' => $pick(['installation_type', 'installation']),
            'dimensions' => $pick(['dimensions_cm', 'dimensions']),
            'remin' => $pick(['remineralization']),
            'tds' => $pick(['tds_reduction_percent']),
            'noise' => $pick(['noise_db']),
            'power' => $pick(['max_power_w', 'power_consumption_w']),
            'warranty' => $pick(['warranty_years']),
            'country' => $this->brand?->country ?? '—',
            'maint' => '—', 'liter' => '—', 'pfas' => '—', 'viruses' => '—', 'bacteria' => '—',
            'nitrates' => '—', 'lead' => '—', 'arsenic' => '—', 'micro' => '—',
        ];
    }

    protected static function booted(): void
    {
        static::saved(function (Product $p) {
            static::flushCatalogCache();
            // Price history: first known price and every change.
            if ($p->price !== null && ($p->wasRecentlyCreated || $p->wasChanged('price'))) {
                $p->priceHistory()->create(['price' => $p->price, 'currency' => $p->currency ?: 'EUR', 'source' => app()->runningInConsole() ? 'import' : (request()->is('api/*') ? 'agent' : 'admin'), 'recorded_at' => now()]);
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
        \Illuminate\Support\Facades\Cache::forget('catalog.js');
        \Illuminate\Support\Facades\Cache::forget('catalog.version');
        \Illuminate\Support\Facades\Cache::forget('catalog.search-index');
    }
}
