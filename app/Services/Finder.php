<?php

namespace App\Services;

use App\Models\Product;
use App\Support\ProductFacts;
use App\Support\Removal;
use Illuminate\Support\Collection;

/** "Find the right system in 2 minutes": scores products against the visitor's answers. */
class Finder
{
    public const USES = [
        'drinking' => ['under-sink-ro', 'direct-flow-ro', 'countertop-ro', 'drinking-water-filters', 'kitchen-water-systems', 'water-dispensers'],
        'house' => ['whole-house', 'water-softeners'],
        'hydrogen' => ['hydrogen-bottles', 'water-ionizers'],
        'office' => ['water-dispensers', 'commercial', 'direct-flow-ro'],
    ];

    public const BUDGETS = ['600' => [0, 600], '1500' => [600, 1500], '3000' => [1500, 3000], 'any' => [0, null]];

    public const HOUSEHOLD_FLOW = ['1' => 0.25, '3' => 0.5, '5' => 0.9];

    /** @return array{results: array, alternatives: array, total: int} */
    public function recommend(array $a): array
    {
        $use = $a['use'] ?? 'drinking';
        $categories = self::USES[$use] ?? self::USES['drinking'];
        $concerns = array_values(array_intersect((array) ($a['concerns'] ?? []), ['pfas', 'lime', 'taste', 'bacteria', 'minerals']));
        $extras = array_values(array_intersect((array) ($a['extras'] ?? []), ['hot_water', 'cold_water', 'sparkling', 'tankless', 'display']));
        $install = $a['install'] ?? 'any';
        [$min, $max] = self::BUDGETS[$a['budget'] ?? 'any'] ?? self::BUDGETS['any'];
        $needFlow = self::HOUSEHOLD_FLOW[$a['household'] ?? '3'] ?? 0.5;

        if (in_array('lime', $concerns, true) && $use === 'drinking') {
            $categories[] = 'water-softeners';
        }

        $query = compact('use', 'concerns', 'extras', 'install', 'min', 'max', 'needFlow');
        $scored = Product::confirmed()->with(['category', 'brand', 'replacementFilters'])
            ->whereHas('category', fn ($q) => $q->whereIn('slug', $categories))
            ->get()
            ->map(fn (Product $p) => $this->score($p, ProductFacts::for($p), $query))
            ->filter()
            ->sortByDesc('score')
            ->values();

        return [
            'results' => $scored->take(3)->values()->all(),
            'alternatives' => $scored->slice(3, 6)->values()->all(),
            'total' => $scored->count(),
        ];
    }

    private function score(Product $p, array $f, array $q): ?array
    {
        $score = 40.0;
        $why = [];
        $minus = [];

        if ($q['install'] === 'no_install') {
            if (! $f['no_installation']) {
                return null;
            }
            $why[] = ['Ohne Installation nutzbar', 'No installation needed'];
        } elseif ($q['install'] === 'under_sink' && $f['no_installation']) {
            return null;
        }

        foreach ($q['concerns'] as $c) {
            if ($c === 'pfas' && $f['ro']) {
                $score += 20;
                $why[] = ['Umkehrosmose entfernt PFAS, Schwermetalle und Rückstände', 'Reverse osmosis removes PFAS, heavy metals and residues'];
            } elseif ($c === 'pfas') {
                $score -= 10;
            }
            if ($c === 'lime' && in_array($p->category?->slug, ['water-softeners', 'whole-house'], true)) {
                $score += 20;
                $why[] = ['Schützt vor Kalk im ganzen Haus', 'Protects against limescale in the whole house'];
            } elseif ($c === 'lime' && $f['ro']) {
                $score += 6;
                $why[] = ['Entfernt Kalk aus dem Trinkwasser', 'Removes limescale from drinking water'];
            }
            if ($c === 'bacteria' && in_array('bacteria', Removal::reduced($p), true)) {
                $score += 12;
                $why[] = ['Entfernt Bakterien aus dem Wasser', 'Removes bacteria from the water'];
            } elseif ($c === 'bacteria' && $f['ro']) {
                $score += 5;
            }
            if ($c === 'minerals' && $f['remineralization']) {
                $score += 12;
                $why[] = ['Remineralisierung für vollen Geschmack', 'Remineralization for full taste'];
            } elseif ($c === 'minerals' && $f['ro']) {
                $score -= 6;
                $minus[] = ['Keine Remineralisierung angegeben', 'No remineralization stated'];
            }
            if ($c === 'taste') {
                $score += 4;
            }
        }

        $labels = ['hot_water' => ['Heißwasser', 'Hot water'], 'cold_water' => ['Kühlung', 'Cooling'], 'sparkling' => ['Sprudelwasser', 'Sparkling water'],
            'tankless' => ['Tanklos (frisch gefiltert)', 'Tankless (freshly filtered)'], 'display' => ['Display / TDS-Anzeige', 'Display / TDS readout']];
        foreach ($q['extras'] as $e) {
            if ($f[$e]) {
                $score += 9;
                $why[] = $labels[$e];
            } else {
                $score -= 5;
                $minus[] = [$labels[$e][0].' nicht angegeben', $labels[$e][1].' not stated'];
            }
        }

        if ($p->price) {
            if ($p->price >= $q['min'] && ($q['max'] === null || $p->price <= $q['max'])) {
                $score += 15;
                $why[] = ['Passt ins Budget', 'Fits your budget'];
            } elseif ($q['max'] !== null && $p->price > $q['max'] * 1.3) {
                $score -= 25;
            } elseif ($q['max'] !== null && $p->price > $q['max']) {
                $score -= 8;
                $minus[] = ['Etwas über Budget', 'Slightly over budget'];
            }
        } else {
            $score -= 5;
            $minus[] = ['Preis nicht veröffentlicht', 'Price not published'];
        }

        if ($q['use'] === 'drinking' && $f['flow_lpm'] !== null) {
            if ($f['flow_lpm'] >= $q['needFlow']) {
                $score += 8;
                $why[] = ['Durchfluss reicht für Ihren Haushalt', 'Flow rate fits your household'];
            } else {
                $score -= 8;
                $minus[] = ['Durchfluss eher knapp für Ihren Haushalt', 'Flow rate may be low for your household'];
            }
        }

        $score += $f['data_score'] * 0.15;
        $card = $p->compareCard();

        return [
            'id' => $card['id'],
            'slug' => $p->slug,
            'url' => '/products/'.$p->slug,
            'brand' => $p->brand_name,
            'name' => $p->name,
            'category_de' => $p->category?->name_de,
            'category_en' => $p->category?->name_en,
            'price' => $p->price,
            'currency' => strtoupper($p->currency ?: 'EUR'),
            'image' => $p->imageUrl(),
            'tco' => $card['tco'] ?? null,
            'score' => round($score, 1),
            'match' => (int) max(10, min(97, round(30 + $score * 0.6))),
            'why' => array_slice(array_values(array_unique($why, SORT_REGULAR)), 0, 4),
            'minus' => array_slice($minus, 0, 2),
            'data_score' => $f['data_score'],
        ];
    }
}
