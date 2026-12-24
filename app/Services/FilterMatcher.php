<?php

namespace App\Services;

use App\Models\Brand;
use App\Models\FilterOffer;
use App\Models\Product;
use App\Models\ReplacementFilter;

/** Links replacement-filter pages of a brand to the systems they fit, by model names on the filter page. */
class FilterMatcher
{
    public function store(Brand $brand, array $data): FilterOffer
    {
        $url = (string) $data['url'];
        $offer = FilterOffer::updateOrCreate(['url_hash' => sha1($url)], [
            'brand_id' => $brand->id,
            'url' => $url,
            'name' => mb_substr((string) $data['name'], 0, 255),
            'model_number' => isset($data['model_number']) ? mb_substr((string) $data['model_number'], 0, 255) : null,
            'price' => is_numeric($data['price'] ?? null) ? $data['price'] : null,
            'currency' => strtoupper((string) ($data['currency'] ?? 'EUR')) ?: 'EUR',
            'lifetime_months' => is_numeric($data['lifetime_months'] ?? null) ? $data['lifetime_months'] : null,
            'image' => $data['image'] ?? null,
            'text' => mb_substr((string) ($data['text'] ?? ''), 0, 60000),
        ]);
        $this->match($offer);

        return $offer;
    }

    /**
     * Unpublished systems get the filter at once (they are reviewed anyway). Published systems only
     * collect the match in pending_product_ids until an admin confirms it.
     *
     * @return int number of systems the offer was linked to
     */
    public function match(FilterOffer $offer): int
    {
        $haystack = self::norm($offer->name.' '.$offer->text);
        $brand = $offer->brand;
        $linked = 0;
        $pending = [];
        foreach (Product::where('brand_id', $offer->brand_id)->get(['id', 'name', 'brand_name', 'status', 'brand_fields']) as $product) {
            if (in_array('filters', $product->brand_fields ?? [], true)) {
                continue; // the brand keeps its own filter list
            }
            $model = trim(preg_replace('/^'.preg_quote((string) ($brand?->name ?? $product->brand_name), '/').'\s*/iu', '', (string) $product->name));
            $needle = self::norm($model);
            $strong = strlen($needle) >= 5 || (strlen($needle) >= 3 && preg_match('/\d/', $needle) && preg_match('/[a-z]/', $needle));
            if (! $strong || ! str_contains($haystack, $needle)) {
                continue;
            }
            $exists = ReplacementFilter::where('product_id', $product->id)->where('source_url', $offer->url)->exists();
            if ($product->status === Product::STATUS_PUBLISHED && ! $exists) {
                $pending[] = $product->id;

                continue;
            }
            $this->link($offer, $product->id);
            $linked++;
        }
        $offer->update(['matched_products' => $linked, 'pending_product_ids' => $pending ?: null]);

        return $linked;
    }

    public function link(FilterOffer $offer, int $productId): void
    {
        ReplacementFilter::updateOrCreate(['product_id' => $productId, 'source_url' => $offer->url], [
            'name' => $offer->name,
            'model_number' => $offer->model_number,
            'price' => $offer->price,
            'currency' => $offer->currency,
            'lifetime_months' => $offer->lifetime_months,
            'origin' => 'agent_page',
        ]);
    }

    /** Admin confirmation for published systems. */
    public function confirmPending(FilterOffer $offer): int
    {
        $ids = (array) ($offer->pending_product_ids ?? []);
        foreach ($ids as $id) {
            if (in_array('filters', Product::find($id)?->brand_fields ?? [], true)) {
                continue;
            }
            $this->link($offer, (int) $id);
        }
        $offer->update(['pending_product_ids' => null, 'matched_products' => $offer->matched_products + count($ids)]);

        return count($ids);
    }

    public function matchBrand(int $brandId): void
    {
        FilterOffer::where('brand_id', $brandId)->get()->each(fn ($o) => $this->match($o));
    }

    private static function norm(string $s): string
    {
        return preg_replace('/[^a-z0-9]+/', '', mb_strtolower(\Illuminate\Support\Str::ascii($s)));
    }
}
