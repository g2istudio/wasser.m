<?php

namespace App\Support;

use App\Models\Product;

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

    public static function for(Product $product, array $assumptions = []): ?array
    {
        $a = array_merge(self::DEFAULTS, $assumptions);
        $filters = $product->relationLoaded('replacementFilters') ? $product->replacementFilters : $product->replacementFilters()->get();
        $filterYear = $filters->map->costPerYear()->filter()->sum();
        // water and power costs are German euro prices: a CHF/USD/GBP price cannot be added to them
        if ($product->price === null || $filterYear <= 0 || strtoupper($product->currency ?: 'EUR') !== 'EUR') {
            return null;
        }

        $pureLitersYear = $a['liters_per_day'] * 365;
        $wastePerLiter = self::wastePerLiter($product);
        $waterYear = $pureLitersYear * (1 + $wastePerLiter) * $a['water_price_m3'] / 1000;
        $standbyW = self::number($product->specs['Standby-Leistung'] ?? $product->specs['standby_power_w'] ?? null) ?? 0;
        $powerYear = $standbyW * 24 * 365 / 1000 * $a['power_price_kwh'];

        $running = $filterYear + $waterYear + $powerYear;
        $total = $product->price + $a['years'] * $running;
        $perLiter = $total / ($pureLitersYear * $a['years']);

        return [
            'years' => $a['years'],
            'price' => round($product->price, 2),
            'filters_per_year' => round($filterYear, 2),
            'water_per_year' => round($waterYear, 2),
            'power_per_year' => round($powerYear, 2),
            'waste_per_liter' => round($wastePerLiter, 2),
            'total5y' => round($total, 0),
            'per_liter' => round($perLiter, 3),
            'total5y_label' => self::eur($total, 0),
            'per_liter_label' => number_format($perLiter * 100, 1, ',', '.').' ct/l',
            'filters_per_year_label' => self::eur($filterYear, 0).' / '.('Jahr'),
            'assumptions' => $a,
        ];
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

    private static function eur(float $v, int $dec): string
    {
        return number_format($v, $dec, ',', '.').' €';
    }
}
