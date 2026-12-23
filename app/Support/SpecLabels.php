<?php

namespace App\Support;

use Illuminate\Support\Str;

/** Human-readable German labels for product spec keys such as "flow_l_min". */
class SpecLabels
{
    private const LABELS = [
        'flow_l_min' => 'Durchfluss (l/min)',
        'membrane_gpd' => 'Membran (GPD)',
        'filtration_stages' => 'Filterstufen',
        'remineralization' => 'Remineralisierung',
        'temperature_levels' => 'Temperaturstufen',
        'temperature_c' => 'Temperatur (°C)',
        'volume_ml' => 'Ausgabemenge (ml)',
        'tap_water_tank_l' => 'Leitungswassertank (l)',
        'pure_water_tank_l' => 'Reinwassertank (l)',
        'cold_water_tank_l' => 'Kaltwassertank (l)',
        'wastewater_ratio' => 'Abwasserverhältnis',
        'dimensions_cm' => 'Abmessungen (cm)',
        'weight_kg' => 'Gewicht (kg)',
        'max_power_w' => 'Max. Leistung (W)',
        'installation' => 'Montage',
        'technology' => 'Technologie',
        'warranty' => 'Garantie',
    ];

    /** Machine key of a known label, so "Durchfluss (l/min)" typed by a brand lands in flow_l_min. */
    public static function keyFor(string $label): ?string
    {
        foreach (self::LABELS as $key => $known) {
            if (mb_strtolower($known) === mb_strtolower(trim($label))) {
                return $key;
            }
        }

        return null;
    }

    /** @return list<string> */
    public static function known(): array
    {
        return array_values(self::LABELS);
    }

    public static function label(string $key): string
    {
        return self::LABELS[$key] ?? Str::ucfirst(str_replace('_', ' ', $key));
    }
}
