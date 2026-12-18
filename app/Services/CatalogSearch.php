<?php

namespace App\Services;

use App\Models\Product;
use App\Support\ProductFacts;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

/**
 * Faceted product search over normalized facts. The catalog is small enough
 * to filter in memory from a cached index; swap for Meilisearch when it grows.
 */
class CatalogSearch
{
    public const FLAG_LABELS = [
        'ro' => ['Umkehrosmose', 'Reverse osmosis'],
        'tankless' => ['Tanklos', 'Tankless'],
        'remineralization' => ['Remineralisierung', 'Remineralization'],
        'hot_water' => ['Heißwasser', 'Hot water'],
        'cold_water' => ['Kühlung', 'Cooling'],
        'sparkling' => ['Sprudelwasser', 'Sparkling water'],
        'uv' => ['UV-Desinfektion', 'UV disinfection'],
        'display' => ['Display', 'Display'],
        'no_installation' => ['Ohne Installation', 'No installation'],
        'certified' => ['Zertifiziert (NSF/DVGW …)', 'Certified (NSF/DVGW …)'],
        'filter_prices' => ['Ersatzfilterpreise bekannt', 'Replacement filter prices known'],
    ];

    public const PRICE_STEPS = [300, 600, 1000, 1500, 2500];

    public function index(): Collection
    {
        return collect(Cache::rememberForever('catalog.search-index', function () {
            return Product::published()->with(['brand', 'category', 'replacementFilters'])->get()->map(function (Product $p) {
                $f = ProductFacts::for($p);
                $certs = collect($p->extra['agent_card']['certifications'] ?? [])->filter(fn ($c) => ($c['status'] ?? '') !== 'not_found');
                $f['certified'] = $certs->isNotEmpty();
                $f['filter_prices'] = $p->replacementFilters->whereNotNull('price')->isNotEmpty();
                $card = $p->compareCard();

                return [
                    'id' => $p->id,
                    'card' => $card,
                    'brand' => $p->brand_name,
                    'category' => $p->category?->slug,
                    'price' => $p->price,
                    'facts' => $f,
                    'text' => mb_strtolower($p->brand_name.' '.$p->name.' '.$p->category_label.' '.($p->category?->name_de).' '.($p->summary ?? '').' '.implode(' ', array_map(fn ($v) => is_scalar($v) ? (string) $v : '', $p->specs ?? []))),
                    'updated' => $p->updated_at?->timestamp,
                ];
            })->values()->all();
        }));
    }

    public function search(array $in): array
    {
        $q = mb_strtolower(trim((string) ($in['q'] ?? '')));
        $cats = array_filter((array) ($in['cat'] ?? []));
        $brands = array_filter((array) ($in['brand'] ?? []));
        $flags = array_intersect(array_filter((array) ($in['f'] ?? [])), array_keys(self::FLAG_LABELS));
        $priceMax = is_numeric($in['price_max'] ?? null) ? (float) $in['price_max'] : null;
        $sort = $in['sort'] ?? 'relevance';

        $all = $this->index();
        $match = function (array $row, ?string $except = null) use ($q, $cats, $brands, $flags, $priceMax) {
            if ($q !== '' && ! collect(preg_split('/\s+/', $q))->every(fn ($w) => str_contains($row['text'], $w))) {
                return false;
            }
            if ($except !== 'cat' && $cats && ! in_array($row['category'], $cats, true)) {
                return false;
            }
            if ($except !== 'brand' && $brands && ! in_array($row['brand'], $brands, true)) {
                return false;
            }
            if ($except !== 'f') {
                foreach ($flags as $fl) {
                    if (empty($row['facts'][$fl])) {
                        return false;
                    }
                }
            }
            if ($except !== 'price' && $priceMax !== null && ($row['price'] === null || $row['price'] > $priceMax)) {
                return false;
            }

            return true;
        };

        $results = $all->filter(fn ($r) => $match($r));
        $results = match ($sort) {
            'price_asc' => $results->sortBy(fn ($r) => $r['price'] ?? PHP_INT_MAX),
            'price_desc' => $results->sortByDesc(fn ($r) => $r['price'] ?? -1),
            'data' => $results->sortByDesc(fn ($r) => $r['facts']['data_score']),
            'newest' => $results->sortByDesc('updated'),
            default => $results->sortByDesc(fn ($r) => $r['facts']['data_score'] + ($q !== '' && str_contains(mb_strtolower($r['brand'].' '.$r['card']['name']), $q) ? 100 : 0)),
        };

        // Facet counts: each facet counts results with all *other* filters applied.
        $catCounts = $all->filter(fn ($r) => $match($r, 'cat'))->countBy('category');
        $brandCounts = $all->filter(fn ($r) => $match($r, 'brand'))->countBy('brand')->sortKeys();
        $flagBase = $all->filter(fn ($r) => $match($r, 'f'));
        $flagCounts = collect(array_keys(self::FLAG_LABELS))->mapWithKeys(fn ($fl) => [$fl => $flagBase->filter(fn ($r) => ! empty($r['facts'][$fl]) && collect($flags)->every(fn ($o) => ! empty($r['facts'][$o])))->count()]);
        $priceBase = $all->filter(fn ($r) => $match($r, 'price'));
        $priceCounts = collect(self::PRICE_STEPS)->mapWithKeys(fn ($s) => [$s => $priceBase->filter(fn ($r) => $r['price'] !== null && $r['price'] <= $s)->count()]);

        return [
            'results' => $results->values(),
            'facets' => ['cat' => $catCounts, 'brand' => $brandCounts, 'f' => $flagCounts, 'price' => $priceCounts],
            'input' => compact('q', 'cats', 'brands', 'flags', 'priceMax', 'sort'),
        ];
    }
}
