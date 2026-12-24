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
        abort_unless(count($parts) === 2, 404);
        $products = Product::confirmed()->with(['brand', 'category', 'replacementFilters'])->whereIn('slug', $parts)->get()->keyBy('slug');
        abort_unless($products->count() === 2, 404);
        $sorted = collect($parts)->sort()->values()->all();
        if ($sorted !== $parts) {
            return redirect('/vergleich/'.implode('-vs-', $sorted), 301);
        }
        [$a, $b] = [$products[$parts[0]], $products[$parts[1]]];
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
        $rows = collect(self::ROWS)->filter(fn ($l, $k) => $this->filled($cards[0][$k] ?? null) || $this->filled($cards[1][$k] ?? null));

        return view('tools.versus', [
            'a' => $a, 'b' => $b, 'cards' => $cards, 'rows' => $rows,
            'cheaper' => ($a->price && $b->price) ? ($a->price <= $b->price ? $a : $b) : null,
            'related' => self::pairsFor($a, 3)->merge(self::pairsFor($b, 3))->reject(fn ($p) => $p === $pair)->unique()->take(6),
        ]);
    }

    private function filled($v): bool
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
