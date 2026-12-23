<?php

namespace App\Support;

use App\Models\Product;
use App\Models\ReplacementFilter;

/**
 * Total cost of ownership over N years: purchase + replacement filters
 * + water (incl. wastewater of RO systems) + standby electricity.
 * Assumptions are explicit and shown on the site.
 */
class Tco
{
    public const DEFAULTS = [
        'years' => 5,
        'liters_per_day' => 10,
        'water_price_m3' => 4.5,   // drinking water + sewage, DE average (€/m³)
        'power_price_kwh' => 0.35, // €/kWh
    ];

    /** Assumptions for softeners: they treat the water of the whole home, not only drinking water. */
    public const SOFTENER = [
        'persons' => 3,
        'liters_per_person_day' => 125,
        'hardness_drop_dh' => 10,  // e.g. from 18 to 8 °dH
        'salt_price_kg' => 0.6,    // €/kg regeneration salt
    ];

    public static function for(Product $product, array $assumptions = []): ?array
    {
        $a = array_merge(self::DEFAULTS, $assumptions);
        $running = self::running($product, $a);
        // water and power costs are German euro prices: a CHF/USD/GBP price cannot be added to them
        if ($product->price === null || $running === null || strtoupper($product->currency ?: 'EUR') !== 'EUR') {
            return null;
        }
        $total = $product->price + $a['years'] * $running['per_year'];
        // a whole-house device filters all water of the home: a price per litre of drinking water says nothing
        $perLiter = $running['household'] ? null : $total / ($a['liters_per_day'] * 365 * $a['years']);

        return [
            'years' => $a['years'],
            'price' => round($product->price, 2),
            'filters_per_year' => round($running['filters'], 2),
            'salt_per_year' => round($running['salt'], 2),
            'water_per_year' => round($running['water'], 2),
            'power_per_year' => round($running['power'], 2),
            'per_year' => round($running['per_year'], 2),
            'waste_per_liter' => round(self::wastePerLiter($product), 2),
            'total5y' => round($total, 0),
            'per_liter' => $perLiter === null ? null : round($perLiter, 3),
            'total5y_label' => ($running['open'] ? 'mind. ' : '').self::eur($total, 0),
            'per_liter_label' => $perLiter === null ? null : number_format($perLiter * 100, 1, ',', '.').' ct/l',
            'filters_per_year_label' => self::eur($running['filters'], 0).' / '.('Jahr'),
            'open' => $running['open'],
            'household' => $running['household'],
            'assumptions' => $a,
        ];
    }

    /**
     * Cost of one year without the purchase price, in euros. null: neither filter prices nor salt consumption are known.
     *
     * @return array{filters:float,salt:float,salt_kg:float,water:float,power:float,per_year:float,open:list<string>,household:bool}|null
     */
    public static function running(Product $product, array $assumptions = []): ?array
    {
        $a = array_merge(self::DEFAULTS, $assumptions);
        $filters = $product->relationLoaded('replacementFilters') ? $product->replacementFilters : $product->replacementFilters()->get();
        $filterYear = 0.0;
        $open = [];
        $counted = $filters->filter->isCounted();
        // "Großer Filterwechsel" every 24 months takes the place of the small one that is due at the same time
        $small = $counted->first(fn ($f) => ! self::isBigService($f) && preg_match('/filterwechsel/iu', $f->name));
        foreach ($counted as $f) {
            $cost = $f->currencyCode() === 'EUR' ? $f->costPerYear() : null;
            if ($cost === null) {
                $open[] = $f->name;
            } elseif ($small?->price && self::isBigService($f)) {
                $cost = max(0, $cost - $small->price * 12 / $f->lifetime_months);
            }
            $filterYear += $cost ?? 0;
        }
        // no membrane among the filters of a reverse osmosis device: the sum is only a minimum, unless one cartridge does it all
        $single = str_starts_with(trim((string) ($product->specs['Filteranzahl'] ?? $product->specs['physical_filter_count'] ?? '')), '1');
        if ($filterYear > 0 && ! $single && in_array($product->category?->slug, ['under-sink-ro', 'direct-flow-ro', 'countertop-ro'], true)
            && ! $counted->contains(fn ($f) => preg_match('/membran|\bRO\b|osmos|filtersatz|filterset|wechselset|\bset\b|satz\b|\din-?1|\d-in-1|all.?in.?one/iu', $f->filter_type.' '.$f->name))) {
            $open[] = 'RO-Membran';
        }
        $softener = $product->category?->slug === 'water-softeners';
        $regeneration = $softener ? self::regeneration($product) : null;
        if ($filterYear <= 0 && ! $regeneration) {
            return null;
        }
        $household = $softener || $product->category?->slug === 'whole-house';
        $litersYear = $a['liters_per_day'] * 365 * (1 + self::wastePerLiter($product));
        if ($household) {
            $litersYear = $regeneration['water_l'] ?? 0;   // the filtered water itself is used anyway
        }
        $water = $litersYear * $a['water_price_m3'] / 1000;
        $standbyW = self::number($product->specs['Standby-Leistung'] ?? $product->specs['standby_power_w'] ?? null) ?? 0;
        $power = $standbyW * 24 * 365 / 1000 * $a['power_price_kwh'];
        $saltKg = $regeneration['salt_kg'] ?? 0.0;
        $salt = $saltKg * self::SOFTENER['salt_price_kg'];

        return ['filters' => $filterYear, 'salt' => $salt, 'salt_kg' => $saltKg, 'water' => $water, 'power' => $power,
            'per_year' => $filterYear + $salt + $water + $power, 'open' => $open, 'household' => $household];
    }

    private static function isBigService(ReplacementFilter $f): bool
    {
        return (bool) preg_match('/^großer filterwechsel/iu', $f->name);
    }

    /**
     * Salt and water a softener needs per year for the household in SOFTENER, from the manufacturer's figures.
     *
     * @return array{salt_kg:float,water_l:float}|null
     */
    private static function regeneration(Product $p): ?array
    {
        $salt = self::middle(Suitability::spec($p, '/^salzverbrauch/'), 'kg');
        $capacity = self::middle(Suitability::spec($p, '/^(austausch|enthärtungs)?kapazität\b(?! zwischen)/'), '(?:°\s?fh?\s*[·×x*]\s*m³|m³\s*[·×x*]\s*°\s?fh?)');
        // "4,5 m³ (bei 35 °f)", "2,5 m³ (bei 35 °f Eingangs- / 7 °f Ausgangshärte)"
        $treated = Suitability::spec($p, '/zwischen zwei regenerationen/');
        if ($capacity === null && $treated && preg_match('/([\d.,]+)\s*m³[^\d]*(\d+)\s*°\s?f(?:[^\d]*(\d+)\s*°\s?f)?/u', $treated, $m)) {
            $capacity = (float) str_replace(',', '.', $m[1]) * ((int) $m[2] - (int) ($m[3] ?? 0));
        }
        // usual setting where only the resin volume is given: 5 °f·m³ per litre of resin
        $resin = self::middle(Suitability::spec($p, '/^harzmenge|^resin_volume/'), 'l');
        $capacity ??= $resin ? $resin * 5 : null;
        if (! $salt || ! $capacity) {
            return null;
        }
        $h = self::SOFTENER;
        $load = $h['persons'] * $h['liters_per_person_day'] * 365 / 1000 * $h['hardness_drop_dh'] * 1.785;
        $times = $load / $capacity;
        $water = self::middle(Suitability::spec($p, '/^wasserverbrauch (pro|je) regeneration/'), 'l');

        return ['salt_kg' => $times * $salt, 'water_l' => $times * ($water ?? 0)];
    }

    /** "1,33 kg pro Regeneration (mittel)", "106 °f·m³ max. / 74 °f·m³ mittel", "1,6 / 2,8 / 5,0 kg (min. / mittel / max.)"; null for ranges. */
    private static function middle(?string $text, string $unit): ?float
    {
        $n = '(\d+(?:[.,]\d+)?)';
        if ($text === null || preg_match("#{$n}\s*[–-]\s*{$n}\s*{$unit}#iu", preg_replace('/\([^)]*\)/u', '', $text)) || preg_match('/pro liter|pro m³/iu', $text)) {
            return null;
        }
        if (preg_match("#{$n}\s*{$unit}\s*mittel#iu", $text, $m) || preg_match("#{$n}\s*/\s*{$n}\s*/\s*{$n}\s*{$unit}.*mittel#iu", $text, $m)) {
            return (float) str_replace(',', '.', $m[2] ?? $m[1]);
        }
        preg_match_all("#{$n}\s*{$unit}(?![\p{L}/])#iu", $text, $all);

        return count($all[1]) === 1 ? (float) str_replace(',', '.', $all[1][0]) : null;
    }

    /** Liters of wastewater per liter of pure water, from "3:1", "1:0.25", "Rückgewinnungsrate 75 %". */
    public static function wastePerLiter(Product $p): float
    {
        $specs = $p->specs ?? [];
        $ratio = $specs['Reinwasser-Abwasser-Verhältnis'] ?? $specs['wastewater_ratio'] ?? $specs['pure_to_drain_ratio'] ?? ($p->extra['compare_card']['wastewater'] ?? null);
        if (is_string($ratio) && preg_match('/(\d+(?:[.,]\d+)?)\s*:\s*(\d+(?:[.,]\d+)?)/', $ratio, $m)) {
            $pure = (float) str_replace(',', '.', $m[1]);
            $waste = (float) str_replace(',', '.', $m[2]);

            return $pure > 0 ? $waste / $pure : 0.0;
        }
        $recovery = self::number($specs['Rückgewinnungsrate'] ?? $specs['recovery_rate_percent'] ?? null);
        if ($recovery && $recovery > 0 && $recovery <= 100) {
            return (100 - $recovery) / $recovery;
        }

        return 0.0;
    }

    public static function number(mixed $v): ?float
    {
        if (is_numeric($v)) {
            return (float) $v;
        }

        return is_string($v) && preg_match('/(\d+(?:[.,]\d+)?)/', $v, $m) ? (float) str_replace(',', '.', $m[1]) : null;
    }

    public static function eur(float $v, int $dec): string
    {
        return number_format($v, $dec, ',', '.').' €';
    }
}
