<?php

namespace App\Services;

use App\Models\Brand;
use App\Models\Product;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;

/** Maps a WaterFilterProduct card from the import agent onto the catalog. */
class AgentProductImporter
{
    /** Card sections whose ProductValue fields become flat specs. */
    private const SPEC_SECTIONS = ['system', 'filtration', 'prefiltration', 'performance', 'water_output',
        'tanks', 'protection', 'electrical', 'physical', 'smart_features'];

    /** @return array{0: Product, 1: bool} product and whether it was created */
    public function import(array $card, string $status): array
    {
        $brandName = trim((string) $this->value($card, 'identity.brand'));
        $model = trim((string) ($this->value($card, 'identity.model') ?? $this->value($card, 'identity.product_name')));
        if ($brandName === '' || $model === '') {
            throw new \InvalidArgumentException('identity.brand.value and identity.model.value are required');
        }

        $card = $this->enrichFromUnmapped($card);
        $brand = $this->brand($brandName, $card);
        $slug = Str::slug($brand->slug.' '.$model);
        $existing = Product::where('slug', $slug)->first();
        // Same manufacturer page, refined model name ("Multi SLIM" → "Multi SLIM Duschfilter"):
        // update that card instead of creating a duplicate.
        if (! $existing && ($sourceUrl = Arr::get($card, 'sources.manufacturer_url'))) {
            $key = self::urlKey($sourceUrl);
            $matches = $key === '' ? collect() : Product::where('brand_id', $brand->id)->whereNotNull('source_url')->get()
                ->filter(fn (Product $p) => self::urlKey($p->source_url) === $key);
            $existing = $matches->count() === 1 ? $matches->first() : null;  // ambiguous: never pick one
        }

        $price = $this->value($card, 'commercial.current_price') ?? $this->value($card, 'commercial.msrp');
        $attributes = [
            'brand_id' => $brand->id,
            'brand_name' => $brand->name,
            'name' => $this->value($card, 'identity.product_name') ?: $model,
            'category_label' => $this->categoryLabel($card['taxonomy'] ?? null),
            // the taxonomy is a profile name ("water_softener"); its label ("Water Softener") maps to a category
            'category_id' => $existing?->category_id ?? \App\Support\Taxonomy::categoryIdFor(
                $this->categoryLabel($card['taxonomy'] ?? null) ?? ($card['taxonomy'] ?? null),
                $model.' '.($this->value($card, 'identity.product_name') ?? '').' '.($this->value($card, 'system.installation_type') ?? '')),
            'price' => is_numeric($price) ? $price : null,
            'currency' => $this->value($card, 'commercial.currency') ?: 'EUR',
            'image' => Arr::get($card, 'image.url') ?: $existing?->image,
            'source_url' => Arr::get($card, 'sources.manufacturer_url') ?: $existing?->source_url,
            'specs' => $this->specs($card),
            'extra' => array_merge($existing?->extra ?? [], [
                'price_excl_vat' => (bool) $this->value($card, 'commercial.price_excludes_vat'),
                'agent_card' => $card,
                'agent_import' => [
                    'canonical_product_id' => $card['canonical_product_id'] ?? null,
                    'schema_version' => $card['schema_version'] ?? null,
                    'imported_at' => now()->toIso8601String(),
                ],
            ]),
        ];

        if ($existing) {
            $this->update($existing, $existing->withoutBrandFields(array_filter($attributes, fn ($v) => $v !== null)));
            $this->syncFilters($existing, $card);

            return [$existing, false];
        }

        $product = Product::create($attributes + [
            'slug' => $slug,
            'legacy_id' => $slug,
            'status' => $status,
        ]);
        $this->syncFilters($product, $card);

        return [$product, true];
    }

    /** URL identity: no scheme, www, fragment or trailing slash; query kept (sorted) without tracking/variant params. */
    public static function urlKey(?string $url): string
    {
        $parts = parse_url(trim((string) $url)) ?: [];
        $host = preg_replace('/^www\./', '', strtolower($parts['host'] ?? ''));
        $path = rtrim(strtolower($parts['path'] ?? ''), '/');
        parse_str($parts['query'] ?? '', $query);
        $query = array_filter($query, fn ($v, $k) => ! preg_match('/^(utm_.*|gclid|fbclid|srsltid|variant|currency|ref|sid|phpsessid|_pos|_sid|_ss)$/i', (string) $k), ARRAY_FILTER_USE_BOTH);
        ksort($query);
        $qs = $query ? '?'.http_build_query($query) : '';

        return ($path === '' && $qs === '') ? '' : $host.$path.$qs;  // a home page never identifies a product
    }

    /** Fields whose agent changes go live at once; everything else needs review on published products. */
    public const AUTO_APPLY = ['price', 'currency'];

    /** A larger price change (up or down) waits as a draft. */
    public const MAX_PRICE_JUMP = 1.4;

    /** @var \App\Models\ProductDraft|null draft created by the last update() */
    public ?\App\Models\ProductDraft $lastDraft = null;

    private function update(Product $product, array $attributes): void
    {
        $this->lastDraft = null;
        if ($product->status !== Product::STATUS_PUBLISHED) {
            $product->fill($attributes)->save();

            return;
        }

        $changes = [];
        foreach ($attributes as $field => $new) {
            if ($field === 'extra') {
                continue;
            }
            $old = $product->{$field};
            if (is_array($new) || is_array($old) ? json_encode($old) !== json_encode($new) : (string) $old !== (string) $new) {
                $changes[$field] = [$old, $new];
            }
        }

        $auto = array_intersect_key($attributes, array_flip(self::AUTO_APPLY));
        $auto = array_filter($auto, fn ($v, $k) => isset($changes[$k]), ARRAY_FILTER_USE_BOTH);
        // a misread price (1928.1 → 19281), a subscription price or another currency never goes live unseen
        $jump = isset($auto['price']) && $product->price > 0
            && ($auto['price'] > $product->price * self::MAX_PRICE_JUMP || $auto['price'] < $product->price / self::MAX_PRICE_JUMP);
        if ($jump || (isset($auto['currency']) && $product->price > 0)) {
            $auto = [];
        }
        $extra = $attributes['extra'] ?? $product->extra;
        $product->fill($auto + ['extra' => array_merge($product->extra ?? [], ['agent_import' => $extra['agent_import'] ?? null])])->save();

        $review = array_diff_key($changes, $auto);
        if ($review) {
            $product->drafts()->where('status', 'pending')->where('source', 'agent')->update(['status' => 'rejected', 'decided_at' => now()]);
            $this->lastDraft = $product->drafts()->create([
                'changes' => $review,
                'proposed' => array_intersect_key($attributes, $review) + ['extra' => $extra],
                'status' => 'pending',
            ]);
        }
    }

    /** Replacement filters from the card replace earlier agent data; manual entries are kept. */
    private function syncFilters(Product $product, array $card): void
    {
        $filters = array_filter((array) ($card['replacement_filters'] ?? []), fn ($f) => is_array($f) && ! empty($f['name']));
        if (! $filters || in_array('filters', $product->brand_fields ?? [], true)) {
            return;
        }
        $product->careItems()->where('origin', 'agent')->delete();
        // rows checked by hand stay; the agent must not list the same filter a second time
        $curated = $product->careItems()->where('origin', 'curated')->get();
        $norm = fn ($v) => preg_replace('/[^\p{L}\p{N}]+/u', '', mb_strtolower((string) $v));
        foreach ($filters as $f) {
            if ($curated->contains(fn ($c) => ($norm($f['model_number'] ?? '') !== '' && $norm($c->model_number) === $norm($f['model_number']))
                || $norm($c->name) === $norm($f['name']) || (! empty($f['source_url']) && $c->source_url === $f['source_url']))) {
                continue;
            }
            $product->replacementFilters()->create([
                'counts' => ! $curated->contains(fn ($c) => $c->isCounted()),
                'name' => mb_substr($f['name'], 0, 255),
                'model_number' => $f['model_number'] ?? null,
                'filter_type' => $f['filter_type'] ?? null,
                'lifetime_months' => is_numeric($f['lifetime_months'] ?? null) ? $f['lifetime_months'] : null,
                'capacity_liters' => is_numeric($f['capacity_liters'] ?? null) ? (int) $f['capacity_liters'] : null,
                'price' => is_numeric($f['price'] ?? null) ? $f['price'] : null,
                'currency' => $f['currency'] ?? 'EUR',
                'source_url' => $f['source_url'] ?? null,
                'origin' => 'agent',
            ]);
        }
    }

    /** Certificates and filter lifetimes the agent read but left in unmapped_attributes. */
    public function enrichFromUnmapped(array $card): array
    {
        $unmapped = array_filter((array) ($card['unmapped_attributes'] ?? []), 'is_array');
        if (! $unmapped) {
            return $card;
        }

        $known = [];
        foreach ((array) ($card['certifications'] ?? []) as $c) {
            $known[] = mb_strtolower(trim((string) ($c['standard'] ?? $c['name'] ?? '')));
        }
        $certs = [];
        $lifetimes = [];
        foreach ($unmapped as $u) {
            $name = trim((string) ($u['original_name'] ?? ''));
            $value = is_scalar($u['value'] ?? null) ? trim((string) $u['value']) : '';
            $text = $name.' '.$value;
            $url = $u['source_url'] ?? null;

            if (preg_match_all('/NSF\s*\/?\s*ANSI\s*((?:\d+)(?:\s*(?:,|\/|und|and|&|\+)\s*(?:NSF\s*\/?\s*ANSI\s*)?\d+)*)/i', $text, $m)) {
                foreach ($m[1] as $nums) {
                    preg_match_all('/\d+/', $nums, $n);
                    foreach ($n[0] as $num) {
                        $certs['NSF/ANSI '.$num] = ['organization' => 'NSF', 'standard' => 'NSF/ANSI '.$num, 'source_url' => $url];
                    }
                }
            }
            foreach (['DVGW' => '/\bDVGW\b/', 'WQA Gold Seal' => '/\bWQA\b/i', 'TÜV' => '/T(Ü|UE|U)V\b/u', 'SGS' => '/\bSGS\b/', 'KTW' => '/\bKTW\b/', 'ACS' => '/\bACS\b/'] as $label => $re) {
                if (preg_match('/zertifi|certif|geprüft|tested|prüf/iu', $text) && preg_match($re, $text)) {
                    $certs[$label] = ['organization' => $label, 'standard' => $label, 'source_url' => $url];
                }
            }

            $unit = '(?:monat\w*|months?|mths?|mos?\.?|mon\.?)(?![a-zäöü])';
            if (preg_match('/lebensdauer|wechsel|standzeit|lifetime|lifespan|life\b|austausch|replace/iu', $name)
                && preg_match('/filter|kartusche|membran|cartridge|membrane/iu', $text)
                && preg_match_all('/(?:([A-Za-z0-9][A-Za-z0-9\-\/\.]*[A-Za-z0-9])\s*[:=]?\s*)?(\d+(?:[.,]\d+)?)\s*(?:-\s*\d+\s*)?'.$unit.'/iu', $value.' '.($u['unit'] ?? ''), $mm, PREG_SET_ORDER)) {
                $label = preg_replace('/(lebensdauer|wechselintervall|standzeit|\(.*?\))/iu', '', $name);
                // trim() works on bytes and would cut "–" in half (broken UTF-8, 500 on import)
                $label = preg_replace('/^[\s:\-–]+|[\s:\-–]+$/u', '', preg_replace('/\b(des|der|die|of|the|wechsel|lifetime|lifespan|life|austausch|replacement|ersatz)\b/iu', '', $label));
                $label = $label !== '' && ! preg_match('/^filters?$/iu', $label) ? $label : 'Ersatzfilter';
                foreach ($mm as $i => $hit) {
                    $code = $hit[1] ?? '';
                    $isCode = $code !== '' && preg_match('/\d/', $code) && preg_match('/[A-Za-z]/', $code);
                    $lifetimes[] = [
                        'name' => $isCode ? $code : $label.(count($mm) > 1 ? ' '.($i + 1) : ''),
                        'model_number' => $isCode ? $code : null,
                        'lifetime_months' => (float) str_replace(',', '.', $hit[2]), 'source_url' => $url];
                }
            }
        }

        foreach ($certs as $standard => $c) {
            if (! in_array(mb_strtolower($standard), $known, true)) {
                $card['certifications'][] = $c + ['scope' => 'unknown', 'derived_from' => 'unmapped_attributes'];
            }
        }
        if ($lifetimes && empty(array_filter((array) ($card['replacement_filters'] ?? []), fn ($f) => is_array($f) && ! empty($f['name'])))) {
            $card['replacement_filters'] = array_values(array_map(fn ($l) => $l + ['derived_from' => 'unmapped_attributes'],
                array_values(array_unique($lifetimes, SORT_REGULAR))));
        }

        return $card;
    }

    private function brand(string $name, array $card): Brand
    {
        $slug = Str::slug($name);
        $brand = Brand::where('slug', $slug)->orWhereRaw('LOWER(name) = ?', [mb_strtolower($name)])->first();
        // a discovery company renamed while its crawl ran ("Tratamientos de agua" -> Depuralba): the cards
        // still carry the old name, the source page's domain finds the company's brand
        if (! $brand && ($host = self::host((string) Arr::get($card, 'sources.manufacturer_url')))) {
            $brand = Brand::whereNotNull('website')->where('discovery_status', 'pending')->get()
                ->first(fn (Brand $b) => self::host((string) $b->website) === $host);
        }

        return $brand ?? Brand::create([
            'slug' => $slug,
            'name' => $name,
            'country' => $this->value($card, 'identity.manufacturer_country'),
            'logo' => Arr::get($card, 'identity.brand_logo.url'),
            'extra' => ['created_by' => 'agent'],
        ]);
    }

    private static function host(string $url): string
    {
        $host = parse_url(str_contains($url, '://') ? $url : "https://{$url}", PHP_URL_HOST) ?: '';

        return preg_replace('/^www\./', '', mb_strtolower($host));
    }

    private function specs(array $card): array
    {
        $specs = [];
        foreach (self::SPEC_SECTIONS as $section) {
            foreach ((array) ($card[$section] ?? []) as $field => $pv) {
                if (is_array($pv) && array_key_exists('value', $pv) && $pv['value'] !== null && $pv['value'] !== '') {
                    $specs[$field] = isset($pv['unit']) && $pv['unit'] !== '' && ! is_bool($pv['value'])
                        ? $pv['value'].' '.$pv['unit'] : $pv['value'];
                }
            }
        }

        return $specs;
    }

    private function value(array $card, string $path): mixed
    {
        return Arr::get($card, $path.'.value');
    }

    private function categoryLabel(?string $taxonomy): ?string
    {
        if (! $taxonomy || str_starts_with($taxonomy, 'UNKNOWN')) {
            return null;
        }

        return Str::of($taxonomy)->afterLast('/')->replace(['_', '-'], ' ')->title()->toString();
    }

}
