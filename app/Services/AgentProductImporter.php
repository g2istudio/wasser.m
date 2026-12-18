<?php

namespace App\Services;

use App\Models\Brand;
use App\Models\Category;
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
            'category_id' => $this->categoryId($card['taxonomy'] ?? null),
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
            // An update never un-publishes a live card or overrides a manual price.
            $existing->fill(array_filter($attributes, fn ($v) => $v !== null))->save();

            return [$existing, false];
        }

        $product = Product::create($attributes + [
            'slug' => $slug,
            'legacy_id' => $slug,
            'status' => $status,
        ]);

        return [$product, true];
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

    private function categoryId(?string $taxonomy): ?int
    {
        $label = $this->categoryLabel($taxonomy);

        return $label ? Category::whereRaw('LOWER(name_en) = ?', [mb_strtolower($label)])->value('id') : null;
    }
}
