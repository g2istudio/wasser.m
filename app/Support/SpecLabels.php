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
        // fields of the import agent (models/product.py)
        'installation_type' => 'Bauart',
        'tankless' => 'Tanklos',
        'separate_faucet_required' => 'Separater Wasserhahn nötig',
        'electricity_required' => 'Stromanschluss erforderlich',
        'professional_installation_required' => 'Einbau durch Fachbetrieb nötig',
        'built_in_pump' => 'Integrierte Pumpe',
        'advertised_stage_count' => 'Anzahl Filterstufen',
        'physical_filter_count' => 'Filteranzahl',
        'membrane_type' => 'Membrantyp',
        'membrane_brand' => 'Membranhersteller',
        'membrane_model' => 'Membranmodell',
        'membrane_pore_size_micron' => 'Porengröße der Membran (µm)',
        'membrane_capacity_gpd' => 'Membranleistung',
        'built_in_prefiltration' => 'Integrierte Vorfiltration',
        'prefilter_stage_count' => 'Vorfilterstufen',
        'prefilter_type' => 'Vorfilter',
        'prefilter_micron_rating' => 'Feinheit des Vorfilters (µm)',
        'membrane_protection' => 'Membranschutz',
        'external_pretreatment_required' => 'Externe Vorbehandlung nötig',
        'softener_required_or_recommended' => 'Enthärter nötig oder empfohlen',
        'sediment_prefilter_required' => 'Sedimentvorfilter nötig',
        'pretreatment_notes' => 'Hinweise zur Vorbehandlung',
        'rated_capacity_gpd' => 'Nennleistung',
        'dispensing_flow_lpm' => 'Durchfluss',
        'recovery_rate_percent' => 'Rückgewinnungsrate',
        'pure_to_drain_ratio' => 'Reinwasser-Abwasser-Verhältnis',
        'wastewater_per_liter_pure' => 'Abwasser pro Liter Reinwasser',
        'minimum_inlet_pressure' => 'Min. Eingangsdruck',
        'maximum_inlet_pressure' => 'Max. Eingangsdruck',
        'minimum_feed_temperature' => 'Min. Eingangstemperatur',
        'maximum_feed_temperature' => 'Max. Eingangstemperatur',
        'feed_tds_min' => 'Min. TDS im Rohwasser',
        'feed_tds_max' => 'Max. TDS im Rohwasser',
        'tds_reduction_percent' => 'TDS-Reduktion',
        'maximum_hardness' => 'Max. Wasserhärte',
        'remineralization_type' => 'Art der Remineralisierung',
        'added_minerals' => 'Zugesetzte Mineralien',
        'ambient_water' => 'Wasser bei Raumtemperatur',
        'cold_water' => 'Kaltwasser',
        'hot_water' => 'Heißwasser',
        'minimum_output_temperature' => 'Min. Ausgabetemperatur',
        'maximum_output_temperature' => 'Max. Ausgabetemperatur',
        'portion_control' => 'Portionierung',
        'minimum_portion_ml' => 'Kleinste Portion',
        'maximum_portion_ml' => 'Größte Portion',
        'raw_water_tank_l' => 'Rohwassertank',
        'purified_water_tank_l' => 'Reinwassertank',
        'pressure_tank_l' => 'Drucktank',
        'hot_water_tank_l' => 'Heißwassertank',
        'backflow_protection' => 'Rückflussschutz',
        'backflow_protection_type' => 'Art des Rückflussschutzes',
        'manufacturer_backflow_technology_name' => 'Rückflussschutz-Technik',
        'leak_detection' => 'Leckageschutz',
        'automatic_shutoff' => 'Automatische Abschaltung',
        'automatic_flush' => 'Automatische Spülung',
        'stagnation_protection' => 'Stagnationsschutz',
        'uv_disinfection' => 'UV-Desinfektion',
        'uv_stage_count' => 'UV-Stufen',
        'microbiological_protection' => 'Mikrobiologischer Schutz',
        'antimicrobial_materials' => 'Antimikrobielle Materialien',
        'voltage' => 'Spannung',
        'frequency_hz' => 'Frequenz',
        'standby_power_w' => 'Standby-Leistung',
        'filtration_power_w' => 'Filtrationsleistung',
        'heating_power_w' => 'Heizleistung',
        'cooling_power_w' => 'Kühlleistung',
        'maximum_power_w' => 'Max. Leistungsaufnahme',
        'ip_rating' => 'Schutzart (IP)',
        'dimensions_raw' => 'Abmessungen',
        'width_mm' => 'Breite (mm)',
        'depth_mm' => 'Tiefe (mm)',
        'height_mm' => 'Höhe (mm)',
        'noise_db' => 'Geräuschpegel',
        'display' => 'Display',
        'inlet_tds_display' => 'TDS-Anzeige Eingang',
        'outlet_tds_display' => 'TDS-Anzeige Ausgang',
        'filter_life_indicator' => 'Filterstatusanzeige',
        'smart_faucet' => 'Intelligenter Wasserhahn',
        'wifi' => 'WLAN',
        'mobile_app' => 'App',
        'error_alerts' => 'Fehlermeldungen',
    ];

    /** Values the import agent writes in English. */
    private const VALUES = [
        'Reverse Osmosis' => 'Umkehrosmose',
        'Ion Exchange Water Softening' => 'Ionenaustausch (Enthärtung)',
        'Salt-Free Water Conditioning' => 'Salzfreie Wasserbehandlung',
        'Water Filtration' => 'Wasserfiltration',
        'Activated Carbon Filtration' => 'Aktivkohlefiltration',
        'Membrane Filtration' => 'Membranfiltration',
        'UV Disinfection' => 'UV-Desinfektion',
        'Water Dispenser' => 'Wasserspender',
        'Under-counter' => 'Untertisch',
        'Under-sink' => 'Untertisch',
        'Under-counter / countertop' => 'Untertisch oder Auftisch',
        'Tabletop' => 'Auftisch',
    ];

    /** Editorial notes and shop fields stored among the specs of old cards; kept in the admin, no technical data for visitors. */
    private const NOTES = ['Datenhinweis', 'Datenquelle', 'Foto', 'Produktstatus', 'Modellstatus', 'Preisstatus', 'Website', 'Anschrift', 'Schlagwörter'];

    /** @return array<string, mixed> specs a visitor sees: filled in and technical */
    public static function visible(?array $specs): array
    {
        return array_filter($specs ?? [], fn ($v, $k) => ! in_array($k, self::NOTES, true) && self::value($v) !== null, ARRAY_FILTER_USE_BOTH);
    }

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

    /** Label for a value that carries its own unit: "Gewicht (kg)" with "350 g" is shown as "Gewicht". */
    public static function labelFor(string $key, mixed $value): string
    {
        return is_string($value) && preg_match('/\d\s*[\p{L}°%µ]/u', $value)
            ? preg_replace('/ \((?:kg|l|l\/min|GPD|°C|ml|cm|mm|W|µm)\)$/u', '', self::label($key)) : self::label($key);
    }

    /** @return array{labels: array<string, string>, values: array<string, string>} */
    private static function englishData(): array
    {
        static $data;

        return $data ??= require resource_path('data/spec-english.php');
    }

    /** English form of a frequent German value ("Untertisch"); null when it is not listed. */
    public static function englishValue(?string $text): ?string
    {
        return self::englishData()['values'][$text ?? ''] ?? null;
    }

    /** English name of a label for the /en pages; null for a German label that is not listed. */
    public static function english(string $key): ?string
    {
        return self::englishData()['labels'][trim($key)] ?? (preg_match('/^[a-z][a-z0-9_]*$/', $key) ? Str::ucfirst(str_replace('_', ' ', $key)) : null);
    }

    /** Text of a value in German; null when the source left it open ("—"), so no empty row is shown. */
    public static function value(mixed $value): ?string
    {
        if (is_bool($value)) {
            return $value ? 'Ja' : 'Nein';
        }
        if ($value === null || is_array($value)) {
            return null;
        }
        $text = trim((string) $value);
        if (preg_match('/^(?:[-–—.]+|n\/a|null|not published|nicht veröffentlicht|not available|keine angabe|k\. ?a\.)?$/iu', $text)) {
            return null;
        }
        $text = preg_replace('/\b(Hz|kg|GPD|W|bar|mm|cm)\s+\1$/u', '$1', $text);  // "50-60 Hz Hz"

        return self::VALUES[$text] ?? $text;
    }
}
