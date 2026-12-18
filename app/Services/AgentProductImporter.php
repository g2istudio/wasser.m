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

        $brand = $this->brand($brandName, $card);
        $slug = Str::slug($brand->slug.' '.$model);
        $existing = Product::where('slug', $slug)->first();

        $price = $this->value($card, 'commercial.current_price') ?? $this->value($card, 'commercial.msrp');
        $attributes = [
            'brand_id' => $brand->id,
            'brand_name' => $brand->name,
            'name' => $this->value($card, 'identity.product_name') ?: $model,
            'category_label' => $this->categoryLabel($card['taxonomy'] ?? null),
            'category_id' => $existing?->category_id ?? \App\Support\Taxonomy::categoryIdFor($card['taxonomy'] ?? null, $model.' '.($this->value($card, 'system.installation_type') ?? '')),
            'price' => is_numeric($price) ? $price : null,
            'currency' => $this->value($card, 'commercial.currency') ?: 'EUR',
            'image' => Arr::get($card, 'image.url') ?: $existing?->image,
            'source_url' => Arr::get($card, 'sources.manufacturer_url') ?: $existing?->source_url,
            'specs' => $this->specs($card),
            'extra' => array_merge($existing?->extra ?? [], [
                'agent_card' => $card,
                'agent_import' => [
                    'canonical_product_id' => $card['canonical_product_id'] ?? null,
                    'schema_version' => $card['schema_version'] ?? null,
                    'imported_at' => now()->toIso8601String(),
                ],
            ]),
        ];

        if ($existing) {
            $this->update($existing, array_filter($attributes, fn ($v) => $v !== null));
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

    /** Fields whose agent changes go live at once; everything else needs review on published products. */
    public const AUTO_APPLY = ['price', 'currency'];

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
        $extra = $attributes['extra'] ?? $product->extra;
        $product->fill($auto + ['extra' => array_merge($product->extra ?? [], ['agent_import' => $extra['agent_import'] ?? null])])->save();

        $review = array_diff_key($changes, $auto);
        if ($review) {
            $product->drafts()->where('status', 'pending')->update(['status' => 'rejected', 'decided_at' => now()]);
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
        if (! $filters) {
            return;
        }
        $product->replacementFilters()->where('origin', 'agent')->delete();
        foreach ($filters as $f) {
            $product->replacementFilters()->create([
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

    private function brand(string $name, array $card): Brand
    {
        $slug = Str::slug($name);
        $brand = Brand::where('slug', $slug)->orWhereRaw('LOWER(name) = ?', [mb_strtolower($name)])->first();

        return $brand ?? Brand::create([
            'slug' => $slug,
            'name' => $name,
            'country' => $this->value($card, 'identity.manufacturer_country'),
            'logo' => Arr::get($card, 'identity.brand_logo.url'),
            'extra' => ['created_by' => 'agent'],
        ]);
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
