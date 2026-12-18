<?php

namespace App\Support;

use App\Models\Product;

/**
 * Normalized facts derived from heterogeneous product data (agent specs,
 * legacy specs, compare card, name). Used by the finder and faceted search.
 */
class ProductFacts
{
    public const FLAGS = [
        'hot_water' => ['Heißwasser', 'hot_water', 'instant-heater'],
        'cold_water' => ['Kaltwasser', 'cold_water', 'cooling'],
        'sparkling' => ['Sprudelwasser', 'sparkling'],
        'remineralization' => ['Remineralisierung', 'remineralization'],
        'tankless' => ['Tanklos', 'tankless'],
        'uv' => ['UV-Desinfektion', 'uv_disinfection'],
        'display' => ['Display', 'outlet_tds_display', 'display'],
        'pump' => ['Integrierte Pumpe', 'built_in_pump', 'pump'],
        'no_installation' => [],
    ];

    public static function for(Product $p): array
    {
        $specs = $p->specs ?? [];
        $card = $p->extra['compare_card'] ?? [];
        $features = $card['features'] ?? [];
        $text = mb_strtolower($p->name.' '.($card['installation'] ?? '').' '.($p->summary ?? ''));

        $facts = [];
        foreach (self::FLAGS as $flag => $keys) {
            $facts[$flag] = false;
            foreach ($keys as $k) {
                if (in_array($k, $features, true) || self::truthy($specs[$k] ?? null)) {
                    $facts[$flag] = true;
                }
            }
        }
        if (preg_match('/sprudel|soda|sparkling|kohlens/u', $text)) {
            $facts['sparkling'] = true;
        }
        if (preg_match('/heiß|hot water|instant/u', $text)) {
            $facts['hot_water'] = true;
        }
        $cat = $p->category?->slug;
        $facts['tankless'] = $facts['tankless'] || $cat === 'direct-flow-ro';
        $facts['no_installation'] = in_array($cat, ['countertop-ro', 'hydrogen-bottles', 'water-ionizers'], true)
            || (bool) preg_match('/tabletop|auftisch|countertop|free-?standing|plug/u', $text);
        $facts['ro'] = in_array($cat, ['under-sink-ro', 'direct-flow-ro', 'countertop-ro', 'commercial'], true)
            || (bool) preg_match('/osmose|osmosis|\bro\b/u', $text.' '.mb_strtolower($card['membrane'] ?? ''));
        $facts['flow_lpm'] = self::flowLpm($p);
        $facts['price'] = $p->price;
        $facts['data_score'] = self::dataScore($p);

        return $facts;
    }

    /** Liters per minute from "0.34 L/min", "1000 GPD", "0,56 GPM". */
    public static function flowLpm(Product $p): ?float
    {
        $specs = $p->specs ?? [];
        $card = $p->extra['compare_card'] ?? [];
        foreach ([$specs['flow_l_min'] ?? null, $specs['Durchfluss'] ?? null, $specs['dispensing_flow_lpm'] ?? null,
            $card['flow'] ?? null, $specs['Membranleistung'] ?? null, $specs['membrane_gpd'] ?? null, $specs['rated_capacity_gpd'] ?? null] as $raw) {
            if ($raw === null || $raw === '' || $raw === '—') {
                continue;
            }
            $str = mb_strtolower(str_replace(',', '.', (string) $raw));
            if (! preg_match('/(\d+(?:\.\d+)?)/', $str, $m)) {
                continue;
            }
            $n = (float) $m[1];
            if (str_contains($str, 'gpm')) {
                return round($n * 3.785, 2);
            }
            if (str_contains($str, 'gpd') || $raw === ($specs['membrane_gpd'] ?? null) || $raw === ($specs['rated_capacity_gpd'] ?? null)) {
                return round($n * 3.785 / 1440, 2);
            }
            if (str_contains($str, 'l/h')) {
                return round($n / 60, 2);
            }
            if (is_numeric($raw) || str_contains($str, 'l/min') || str_contains($str, 'lpm')) {
                return round($n, 2);
            }
        }

        return null;
    }

    /** 0..100: how complete the comparable data of a product is. */
    public static function dataScore(Product $p): int
    {
        $card = $p->extra['compare_card'] ?? $p->compareCard();
        $keys = ['flow', 'maint', 'membrane', 'pfas', 'bacteria', 'lead', 'tds', 'remin', 'noise', 'power', 'warranty', 'installation', 'stages', 'dimensions'];
        $filled = collect($keys)->filter(fn ($k) => ! in_array(mb_strtolower(trim((string) ($card[$k] ?? '—'))), ['—', '', 'not published', 'not specified', 'n/a'], true))->count();
        $score = $filled / count($keys) * 80 + ($p->price ? 10 : 0) + ($p->image ? 10 : 0);

        return (int) round($score);
    }

    private static function truthy(mixed $v): bool
    {
        if (is_bool($v)) {
            return $v;
        }
        if (! is_string($v) && ! is_numeric($v)) {
            return false;
        }
        $v = mb_strtolower(trim((string) $v));

        return $v !== '' && ! in_array($v, ['—', '-', 'nein', 'no', 'false', '0', 'not published', 'n/a', 'nicht vorhanden'], true);
    }
}
