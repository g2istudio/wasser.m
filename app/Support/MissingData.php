<?php

namespace App\Support;

use App\Models\Product;

/**
 * What a product card still lacks and the manufacturer has to be asked for.
 * The list follows from the empty fields, so it shrinks by itself when data arrives;
 * only what does not apply to a device (products.missing_na) is recorded by hand.
 */
class MissingData
{
    private const RO = ['under-sink-ro', 'direct-flow-ro', 'countertop-ro', 'commercial'];

    private const POWERED = ['direct-flow-ro', 'countertop-ro', 'water-dispensers', 'kitchen-water-systems', 'water-ionizers', 'commercial'];

    private const PORTABLE = ['hydrogen-bottles', 'components'];

    /**
     * field => [German question, English question, pattern of the spec keys that answer it, only these categories, not these].
     * Patterns see the machine key and the German label ("maximum_inlet_pressure max. eingangsdruck").
     */
    private const SPECS = [
        'capacity' => ['Leistung / Durchfluss (l/min, l/h oder GPD)', 'Capacity / flow rate (l/min, l/h or GPD)',
            '/durchfluss|flow|_gpd|ro-leistung|membranleistung|nennleistung|tagesleistung|filterleistung|reinwasserleistung|permeatleistung|flussrate|production_l|^kapazität\b/', [], ['hydrogen-bottles']],
        'stages' => ['Anzahl und Art der Filterstufen', 'Number and type of filter stages',
            '/stage|stufe|^filtration\b|filterfolge/', ['under-sink-ro', 'direct-flow-ro', 'countertop-ro', 'drinking-water-filters', 'kitchen-water-systems'], []],
        'fineness' => ['Filterfeinheit (µm)', 'Filter fineness (µm)', '/feinheit|micron|porengr|genauigkeit/', ['drinking-water-filters', 'whole-house'], []],
        'filter_capacity' => ['Filterkapazität bzw. Standzeit (Liter oder Monate)', 'Filter capacity or service life (litres or months)',
            '/filterkapaz|lebensdauer|standzeit|laufzeit|filterwechsel|wechselinterval|filterinterval|reinigungsvolumen/', ['drinking-water-filters', 'under-sink-ro', 'direct-flow-ro', 'countertop-ro'], []],
        'drain_ratio' => ['Verhältnis Reinwasser zu Abwasser', 'Pure water to drain ratio', '/abwasser|ratio|recovery|rückgewinn|reinwasserverh|wirkungsgrad/', self::RO, []],
        'resin' => ['Harzmenge (l)', 'Resin volume (l)', '/harz|resin/', ['water-softeners'], []],
        'softening_capacity' => ['Enthärtungskapazität (°dH × m³) und Salzverbrauch pro Regeneration', 'Exchange capacity and salt consumption per regeneration',
            '/kapazit|salz|salt/', ['water-softeners'], []],
        'pressure' => ['Betriebsdruck (min./max., bar)', 'Operating pressure (min/max, bar)', '/druck(?!tank|erh)|pressure(?!_tank)/', [], self::PORTABLE],
        'temperature' => ['Zulässige Wassertemperatur (min./max., °C)', 'Permitted water temperature (min/max, °C)',
            '/(eingangs|zulauf|wasser|betriebs)temperatur|feed_temperature|^temperatur\b/', [], self::PORTABLE],
        'connection' => ['Anschlussgröße', 'Connection size', '/anschl(uss|üsse)(?!.*erforderlich)|connection|gewinde/', ['whole-house', 'water-softeners', 'under-sink-ro', 'direct-flow-ro'], []],
        'dimensions' => ['Abmessungen (B × T × H)', 'Dimensions (W × D × H)', '/abmess|dimension|maße|höhe|_mm\b|durchmesser/', [], []],
        'weight' => ['Gewicht (kg)', 'Weight (kg)', '/gewicht|weight/', [], ['components']],
        'power' => ['Spannung und Leistungsaufnahme (V, W)', 'Voltage and power consumption (V, W)',
            '/_power_w|voltage|spannung|strom(?!anschluss)|leistungsaufnahme|elektr|power_consumption/', self::POWERED, []],
        'noise' => ['Geräuschpegel (dB)', 'Noise level (dB)', '/noise|geräusch|lautst/', ['direct-flow-ro', 'countertop-ro', 'water-dispensers'], []],
        'remineralization' => ['Remineralisierung (ja/nein, welche Mineralien)', 'Remineralisation (yes/no, which minerals)', '/mineral/', ['under-sink-ro', 'direct-flow-ro', 'countertop-ro'], []],
        'installation' => ['Installationsart', 'Installation type', '/install|bauart|montage|einbau/', [], self::PORTABLE],
        'warranty' => ['Garantiedauer', 'Warranty period', '/garantie|gewährleistung|warranty/', [], ['components']],
    ];

    /** Fields outside the specs. */
    private const OTHER = [
        'price' => ['Unverbindliche Preisempfehlung inkl. MwSt.', 'Recommended retail price incl. VAT'],
        'photo' => ['Produktfoto mit Erlaubnis zur Veröffentlichung', 'Product photo with permission to publish'],
        'filters' => ['Ersatzfilter: Artikelnummern, Preise und Standzeiten', 'Replacement filters: model numbers, prices and service life'],
        'filter_details' => ['Ersatzfilter: fehlende Preise oder Wechselintervalle einzelner Filter', 'Replacement filters: missing prices or change intervals of single filters'],
        'spare_parts' => ['Ersatzteile: Artikelnummern, Preise und Bezugsquelle', 'Spare parts: article numbers, prices and where to buy them'],
        'spare_supply' => ['Wie viele Jahre Ersatzteile lieferbar sind', 'For how many years spare parts are supplied'],
        'removal' => ['Reduktionsraten in Prozent mit Prüfbericht (Kalk, PFAS, Nitrat, Blei, Chlor, Bakterien)', 'Reduction rates in percent with test report (limescale, PFAS, nitrate, lead, chlorine, bacteria)'],
        'persons' => ['Empfohlene Haushaltsgröße (Personen)', 'Recommended household size (people)'],
        'hardness' => ['Maximal zulässige Wasserhärte (°dH)', 'Maximum permitted water hardness (°dH)'],
        'site' => ['Voraussetzungen vor Ort: Steckdose und Abfluss nötig (ja/nein)', 'Requirements on site: power socket and drain needed (yes/no)'],
        'video' => ['Video zu Einbau und Filterwechsel (Link)', 'Video on installation and filter change (link)'],
        'documents' => ['Datenblatt und Bedienungsanleitung (PDF)', 'Data sheet and user manual (PDF)'],
        'certificates' => ['Zertifikate (z. B. NSF/ANSI 42/53/58, DVGW) mit Zertifikatsnummer', 'Certificates (e.g. NSF/ANSI 42/53/58, DVGW) with certificate number'],
        'lab' => ['Unabhängige Laborberichte zur Schadstoffreduktion', 'Independent lab reports on contaminant reduction'],
    ];

    /** @return list<string> missing fields in the order of the letter */
    public static function for(Product $p): array
    {
        $category = $p->category?->slug;
        $na = $p->missing_na ?? [];
        $keys = [];
        foreach ($p->specs ?? [] as $key => $value) {
            if (SpecLabels::value($value) !== null) {
                $keys[] = mb_strtolower($key.' '.SpecLabels::label((string) $key));
                // old cards: "Leistung" = "3 Filterstufen"
                if (is_string($value) && preg_match('/\d+\s*-?\s*(?:stufig|(?:filter)?stufen)/iu', $value)) {
                    $keys[] = 'filterstufen';
                }
            }
        }
        $missing = [];
        foreach (self::SPECS as $field => [, , $pattern, $only, $not]) {
            if (in_array($field, $na, true) || ($only && ! in_array($category, $only, true)) || in_array($category, $not, true)) {
                continue;
            }
            if (($field === 'warranty' && Care::warranty($p) !== null)
                || ($field === 'filter_capacity' && $p->replacementFilters->contains(fn ($f) => $f->lifetime_months > 0))) {
                continue;
            }
            if (! array_filter($keys, fn ($k) => preg_match($pattern.'u', $k))) {
                $missing[] = $field;
            }
        }
        $suitable = collect(Suitability::rows($p))->keyBy('field');
        $isOpen = fn (string $field) => $suitable->has($field) && $suitable[$field]['value_de'] === null;
        $component = $category === 'components';
        $noFilters = $component || in_array($category, ['hydrogen-bottles', 'water-softeners'], true);
        $priced = $p->replacementFilters->whereNotNull('price')->isNotEmpty();
        $answered = [
            'price' => (float) $p->price > 0,
            'photo' => $p->photo() !== Product::PHOTO_PLACEHOLDER,
            'filters' => $noFilters || $priced,
            'filter_details' => $noFilters || ! $priced || ! $p->replacementFilters->contains(fn ($f) => $f->isCounted() && ($f->price === null || ! $f->lifetime_months)),
            'spare_parts' => $component || $p->spareParts->isNotEmpty(),
            'spare_supply' => $component || Care::supply($p) !== null,
            'removal' => $noFilters || ! empty($p->care['removes']),
            'persons' => ! $isOpen('persons'),
            'hardness' => ! $isOpen('hardness'),
            'site' => ! $isOpen('socket') && ! $isOpen('drain'),
            'video' => in_array($category, self::PORTABLE, true) || Care::videos($p) !== [],
            'documents' => ! empty($p->documents),
            'certificates' => $p->certificates() !== [],
            'lab' => in_array($category, ['components', 'water-softeners', 'whole-house'], true) || $p->labResults() !== [],
        ];
        foreach ($answered as $field => $ok) {
            if (! $ok && ! in_array($field, $na, true)) {
                $missing[] = $field;
            }
        }

        return $missing;
    }

    public static function label(string $field, string $locale = 'de'): string
    {
        return (self::SPECS[$field] ?? self::OTHER[$field] ?? [$field, $field])[$locale === 'en' ? 1 : 0];
    }

    /** @return array<string, string> field => German question */
    public static function options(): array
    {
        return array_map(fn (array $f) => $f[0], self::SPECS + self::OTHER);
    }

    /**
     * Stores the current list on the card (for filters in the admin). Written past the model: it runs inside "saved",
     * where a second save would hide the changes of the first from wasChanged(), and the public page stays the same.
     */
    public static function refresh(Product $p): void
    {
        $missing = self::for((clone $p)->load('replacementFilters', 'spareParts', 'category'));
        if ($p->missing_fields !== $missing) {
            Product::whereKey($p->getKey())->toBase()->update(['missing_fields' => json_encode($missing)]);
            $p->setAttribute('missing_fields', $missing)->syncOriginalAttribute('missing_fields');
        }
    }
}
