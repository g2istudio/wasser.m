<?php

namespace App\Support;

use App\Models\Product;

/** Manufacturer PDFs of a product: links for the visitor and values the agent read in them. */
class ProductDocuments
{
    /** type => [de, en] */
    public const TYPES = [
        'datasheet' => ['Datenblatt', 'Data sheet'],
        'brochure' => ['Broschüre', 'Brochure'],
        'manual' => ['Anleitung', 'Manual'],
        'lab_report' => ['Prüfbericht', 'Test report'],
        'certificate' => ['Zertifikat / Erklärung', 'Certificate / declaration'],
        'document' => ['Dokument', 'Document'],
    ];

    /** field => [de, en, spec keys that already show this value] */
    public const FACTS = [
        'flow' => ['Durchfluss', 'Flow rate', ['flow_l_min', 'dispensing_flow_lpm', 'flow', 'durchfluss']],
        'daily_output' => ['Tagesleistung', 'Daily output', ['rated_capacity_gpd', 'membrane_gpd', 'membrane_capacity_gpd', 'tagesleistung']],
        'stages' => ['Filterstufen', 'Filter stages', ['filtration_stages', 'advertised_stage_count', 'filterstufen']],
        'filter_fineness' => ['Filterfeinheit', 'Filter fineness', ['membrane_pore_size_micron', 'filterfeinheit']],
        'pressure' => ['Betriebsdruck', 'Operating pressure', ['minimum_inlet_pressure', 'maximum_inlet_pressure', 'betriebsdruck', 'wasserdruck']],
        'water_temperature' => ['Wassertemperatur', 'Water temperature', ['minimum_feed_temperature', 'maximum_feed_temperature', 'wassertemperatur']],
        'waste_ratio' => ['Verhältnis Rein-/Abwasser', 'Pure/waste water ratio', ['pure_to_drain_ratio', 'wastewater_ratio', 'abwasserverhaltnis']],
        'recovery' => ['Wasserausbeute', 'Water recovery', ['recovery_rate_percent']],
        'max_tds' => ['Max. TDS im Eingangswasser', 'Max. inlet TDS', ['feed_tds_max']],
        'max_hardness' => ['Wasserhärte', 'Water hardness', ['maximum_hardness']],
        'filter_change' => ['Filterwechsel', 'Filter change', ['filterwechsel']],
        'membrane_change' => ['Membranwechsel', 'Membrane change', ['membranwechsel']],
        'filter_capacity' => ['Filterkapazität', 'Filter capacity', ['filterkapazitat']],
        'tank_volume' => ['Tankvolumen', 'Tank volume', ['pressure_tank_l', 'purified_water_tank_l', 'raw_water_tank_l', 'tankvolumen']],
        'connection' => ['Anschluss', 'Connection', ['anschluss', 'connection']],
        'dimensions' => ['Abmessungen', 'Dimensions', ['dimensions_raw', 'dimensions_cm', 'abmessungen', 'masse']],
        'weight' => ['Gewicht', 'Weight', ['weight_kg', 'gewicht']],
        'voltage' => ['Spannung', 'Voltage', ['voltage', 'spannung']],
        'power' => ['Leistung', 'Power', ['maximum_power_w', 'max_power_w', 'leistung']],
        'noise' => ['Geräuschpegel', 'Noise level', ['noise_db', 'gerauschpegel']],
        'warranty' => ['Garantie', 'Warranty', ['warranty', 'garantie']],
        'standards' => ['Im Dokument genannte Normen', 'Standards named in the document', []],
    ];

    private const LANGUAGES = ['de' => 'Deutsch', 'en' => 'English', 'fr' => 'Français', 'it' => 'Italiano',
        'es' => 'Español', 'nl' => 'Nederlands', 'multi' => 'DE/EN/…'];

    /** @return list<array{url:string,title:string,type_de:string,type_en:string,note:string}> */
    public static function links(Product $product): array
    {
        $out = [];
        foreach ((array) $product->documents as $d) {
            if (! is_array($d) || ! preg_match('#^https?://#i', (string) ($d['url'] ?? ''))) {
                continue;
            }
            [$de, $en] = self::TYPES[$d['type'] ?? ''] ?? self::TYPES['document'];
            $pages = (int) ($d['pages'] ?? 0);
            $out[] = ['url' => $d['url'], 'title' => trim((string) ($d['title'] ?? '')) ?: $de, 'type_de' => $de, 'type_en' => $en,
                'note' => implode(', ', array_filter(['PDF', self::LANGUAGES[$d['language'] ?? ''] ?? null, $pages > 0 ? $pages.' S.' : null]))];
        }

        return $out;
    }

    /**
     * Values from the documents the card does not show yet, in a fixed order.
     *
     * @return list<array{de:string,en:string,value_de:string,value_en:string,url:string}>
     */
    public static function facts(Product $product): array
    {
        $shown = [];
        foreach ((array) $product->specs as $key => $value) {
            if ($value !== null && $value !== '' && ! is_array($value)) {
                $shown[\Illuminate\Support\Str::slug((string) $key, '_')] = true;
            }
        }
        $values = [];
        foreach ((array) $product->documents as $d) {
            foreach ((array) ($d['facts'] ?? []) as $f) {
                if (is_array($f) && isset(self::FACTS[$f['field'] ?? '']) && ! isset($values[$f['field']])) {
                    $values[$f['field']] = ['value' => (string) ($f['value'] ?? ''), 'url' => (string) ($d['url'] ?? '')];
                }
            }
        }
        $out = [];
        foreach (self::FACTS as $field => [$de, $en, $keys]) {
            if (! isset($values[$field]) || $values[$field]['value'] === '' || array_intersect_key($shown, array_flip($keys))) {
                continue;
            }
            $value = $values[$field]['value'];
            $out[] = ['de' => $de, 'en' => $en, 'value_de' => $value, 'value_en' => self::english($value), 'url' => $values[$field]['url']];
        }

        return $out;
    }

    private static function english(string $value): string
    {
        $value = str_replace(['Monate', 'Jahre', '/Tag'], ['months', 'years', '/day'], $value);

        return preg_replace('/(?<=\d),(?=\d)/', '.', $value);
    }
}
