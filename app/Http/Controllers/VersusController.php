<?php

namespace App\Http\Controllers;

use App\Models\Product;
use Illuminate\Support\Collection;

/** SEO pages "A vs B": /vergleich/{a}-vs-{b}, slugs in alphabetical order. */
class VersusController extends Controller
{
    public const ROWS = [
        'cat_de' => ['Kategorie', 'Category'],
        'price' => ['Preis', 'Price'],
        'tco' => ['Gesamtkosten 5 Jahre', 'Total cost 5 years'],
        'flow' => ['Leistung', 'Capacity'],
        'stages' => ['Filterstufen', 'Filter stages'],
        'membrane' => ['Technologie', 'Technology'],
        'installation' => ['Installation', 'Installation'],
        'remin' => ['Remineralisierung', 'Remineralisation'],
        'maint' => ['Wartung pro Jahr', 'Maintenance per year'],
        'liter' => ['Kosten pro Liter', 'Cost per litre'],
        'pfas' => ['PFAS', 'PFAS'],
        'nitrates' => ['Nitrat', 'Nitrate'],
        'lead' => ['Blei', 'Lead'],
        'bacteria' => ['Bakterien', 'Bacteria'],
        'micro' => ['Mikroplastik', 'Microplastics'],
        'noise' => ['Geräusch', 'Noise'],
        'power' => ['Strom', 'Power'],
        'dimensions' => ['Abmessungen', 'Dimensions'],
        'warranty' => ['Garantie', 'Warranty'],
        'country' => ['Herkunft der Marke', 'Brand country'],
    ];

    public function show(string $pair)
    {
        $parts = explode('-vs-', $pair);
        if (count($parts) !== 2) {
            return PageController::notFound();
        }
        $products = Product::confirmed()->with(['brand', 'category', 'replacementFilters'])->whereIn('slug', $parts)->get()->keyBy('slug');
        if ($products->count() !== 2) {
            return PageController::notFound();
        }
        $sorted = collect($parts)->sort()->values()->all();
        if ($sorted !== $parts) {
            return redirect('/vergleich/'.implode('-vs-', $sorted), 301);
        }
        [$a, $b] = [$products[$parts[0]], $products[$parts[1]]];
        $cards = self::cards($a, $b);
        $rows = collect(self::ROWS)->filter(fn ($l, $k) => self::filled($cards[0][$k] ?? null) || self::filled($cards[1][$k] ?? null));

        return view('tools.versus', [
            'a' => $a, 'b' => $b, 'cards' => $cards, 'rows' => $rows,
            'indexable' => self::indexable($a, $b, $cards), 'lead' => self::lead($a, $b, $cards),
            'cheaper' => ($a->price && $b->price) ? ($a->price <= $b->price ? $a : $b) : null,
            'related' => self::pairsFor($a, 3)->merge(self::pairsFor($b, 3))->reject(fn ($p) => $p === $pair)->unique()->take(6),
        ]);
    }

    /** Comparison values of both devices. @return array{0: array, 1: array} */
    private static function cards(Product $a, Product $b): array
    {
        $cards = [$a->compareCard(), $b->compareCard()];
        foreach ([$a, $b] as $i => $p) {
            if ($p->price) {
                $cards[$i]['price'] = $p->money($p->price).(($p->extra['price_excl_vat'] ?? false) ? ' zzgl. MwSt.' : '');
            }
            foreach ($cards[$i] as $k => $v) {
                $cards[$i][$k] = is_string($v) ? (['Yes' => 'Ja', 'No' => 'Nein', 'Filter-dependent' => 'Filterabhängig'][$v] ?? $v) : $v;
            }
        }
        $cards[0]['tco'] = $a->tco()['total5y_label'] ?? '—';
        $cards[1]['tco'] = $b->tco()['total5y_label'] ?? '—';

        return $cards;
    }

    /**
     * Only comparisons with something to compare are offered to search engines: two brands, both with a euro price
     * and at least MIN_ROWS values known for both devices. The others stay reachable for visitors (noindex).
     */
    public const MIN_ROWS = 8;

    private static function indexable(Product $a, Product $b, ?array $cards = null): bool
    {
        $euro = fn (Product $p) => $p->price && strtoupper($p->currency ?: 'EUR') === 'EUR';
        if (! $euro($a) || ! $euro($b) || $a->brand_id === $b->brand_id || $a->category_id !== $b->category_id
            || in_array($a->category?->slug, ['components', 'commercial', null], true)) {
            return false;
        }
        $cards ??= self::cards($a, $b);

        return collect(array_keys(self::ROWS))->filter(fn ($k) => self::filled($cards[0][$k] ?? null) && self::filled($cards[1][$k] ?? null))->count() >= self::MIN_ROWS;
    }

    /**
     * Comparison pages for the sitemap and for links on the home and category pages. Counting them takes seconds and products
     * change all day: visitors get the last list, a new one is counted after the response. Hidden products drop out at once.
     *
     * @return Collection<int,string>
     */
    public static function indexablePairs(): Collection
    {
        // after an emptied cache one request counts, the others show no pairs for these seconds instead of blocking every worker
        $first = \Illuminate\Support\Facades\Cache::has('versus.indexable') ? null : \Illuminate\Support\Facades\Cache::lock('versus.indexable.first', 60);
        if ($first && ! $first->get()) {
            return collect();
        }
        $pairs = \Illuminate\Support\Facades\Cache::flexible('versus.indexable', [600, 604800], function () {
            $products = Product::confirmed()->whereNotNull('price')->whereNotNull('category_id')->with(['brand', 'category', 'replacementFilters'])->get()->keyBy('slug');

            return self::allPairs()->filter(function ($pair) use ($products) {
                [$a, $b] = explode('-vs-', $pair);

                return isset($products[$a], $products[$b]) && self::indexable($products[$a], $products[$b]);
            })->values()->all();
        });
        $first?->release();
        $live = Product::confirmed()->pluck('id', 'slug');

        return collect($pairs)->filter(function ($pair) use ($live) {
            [$a, $b] = explode('-vs-', $pair);

            return isset($live[$a], $live[$b]);
        })->values();
    }

    /** One sentence with the real difference, in both languages. @return array{de: string, en: string} */
    private static function lead(Product $a, Product $b, array $cards): array
    {
        $de = $a->fullName().' und '.$b->fullName().' im direkten Vergleich.';
        $en = $a->fullName().' and '.$b->fullName().' compared side by side.';
        if ($a->price && $b->price && strtoupper($a->currency ?: 'EUR') === strtoupper($b->currency ?: 'EUR') && $a->price != $b->price) {
            [$low, $high] = $a->price < $b->price ? [$a, $b] : [$b, $a];
            $diff = $high->price - $low->price;
            $de .= ' '.$low->fullName().' kostet '.$low->money($diff).' weniger.';
            $en .= ' '.$low->fullName().' costs '.$low->money($diff).' less.';
        }
        [$x, $y] = [$cards[0]['tco'] ?? null, $cards[1]['tco'] ?? null];
        if (self::filled($x) && self::filled($y) && is_string($x) && is_string($y)) {
            $de .= " Gesamtkosten über fünf Jahre: $x gegenüber $y.";
            $en .= ' Total cost over five years: '.str_replace('mind. ', 'at least ', "$x versus $y").'.';
        }

        return ['de' => $de, 'en' => $en];
    }

    private static function filled($v): bool
    {
        return $v !== null && $v !== '' && $v !== '—' && $v !== '-';
    }

    /** Comparable products: same category, closest price. @return Collection<int,string> pair slugs */
    public static function pairsFor(Product $p, int $limit = 3, ?Collection $pool = null): Collection
    {
        if ($p->needs_check) {
            return collect();
        }
        $pool ??= Product::confirmed()->where('category_id', $p->category_id)->whereKeyNot($p->id)->get(['id', 'slug', 'price', 'category_id']);

        return $pool->where('category_id', $p->category_id)->where('id', '!=', $p->id)
            ->sortBy(fn ($o) => abs(($o->price ?? 1e6) - ($p->price ?? 1e6)))->take($limit)
            ->map(fn ($o) => collect([$p->slug, $o->slug])->sort()->implode('-vs-'))->values();
    }

    /** Every comparison page linked from the site (for the sitemap). */
    public static function allPairs(): Collection
    {
        $pool = Product::confirmed()->whereNotNull('category_id')->get(['id', 'slug', 'price', 'category_id']);

        return $pool->flatMap(fn ($p) => self::pairsFor($p, 3, $pool))->unique()->values();
    }
}
