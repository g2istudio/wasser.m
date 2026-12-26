<?php

namespace App\Support;

use App\Models\Product;

/**
 * Checkbox filters of /products: what a device takes out of the water, extras and the number of filter stages.
 * A device only matches what its manufacturer states or what its filter technology is made for (see Removal).
 * "No information" never matches.
 */
class CatalogFilters
{
    /** group => [de, en, options: key => [de, en]]. The keys are the values of `filters` in the catalogue cards. */
    public const GROUPS = [
        'needs' => ['Besondere Anforderungen', 'Special requirements', [
            'limescale' => ['Gegen Kalk', 'Against limescale'],
            'bacteria' => ['Entfernt Bakterien', 'Removes bacteria'],
            'viruses' => ['Entfernt Viren', 'Removes viruses'],
            'minerals' => ['Mit Mineralisierung', 'With mineralization'],
            'childlock' => ['Mit Kindersicherung', 'With child lock'],
        ]],
        'protection' => ['Weitere Schutzfunktionen', 'Additional protection', [
            'chlorine' => ['Schutz vor Chlor', 'Protection from chlorine'],
            'rust' => ['Schutz vor Rost und Sediment', 'Protection from rust and sediment'],
            'pollutants' => ['Schutz vor Schadstoffen (Schwermetalle, PFAS, Pestizide)', 'Protection from pollutants (heavy metals, PFAS, pesticides)'],
        ]],
    ];

    /** Offered numbers of filter stages; the last one means "or more". */
    public const STAGES = [2, 3, 4, 5, 6];

    private const POLLUTANTS = ['heavy_metals', 'lead', 'arsenic', 'pfas', 'pesticides', 'pharma', 'nitrate'];

    /** @return list<string> */
    public static function keys(Product $p): array
    {
        $reduced = Removal::reduced($p);
        $device = ! in_array($p->category?->slug, ['components', 'hydrogen-bottles'], true);
        $text = self::text($p);

        return array_keys(array_filter([
            'limescale' => in_array('hardness', $reduced, true) || ($device && (Removal::checked($p, 'scale') ?? preg_match('/anti-?scale|kalkschutz(?!filter)/iu', $p->category_label.' | '.$p->name))),
            'bacteria' => in_array('bacteria', $reduced, true),
            'viruses' => in_array('viruses', $reduced, true),
            'minerals' => $device && self::minerals($p),
            'childlock' => $device && preg_match('/kindersicherung(?!: (?:nein|no|—|-))|kindersperre|child ?lock/iu', $text),
            'chlorine' => in_array('chlorine', $reduced, true),
            'rust' => in_array('sediment', $reduced, true) || ($device && Removal::checked($p, 'sediment') !== false && preg_match('/\biron\b|sediment|rückspülfilter|(?<!kalk|geräte|vorgeschalteten )schutzfilter|feinfilter|partikelfilter|backwash filter|self-cleaning filter|\bPP\b(?=[^|]{0,12}(?:µm|mikron|filter|baumwolle))/iu', self::text($p, true))),
            'pollutants' => (bool) array_intersect(self::POLLUTANTS, $reduced),
        ]));
    }

    /** @return list<int> several for a model sold with different numbers of stages */
    public static function stages(Product $p): array
    {
        foreach (['advertised_stage_count', 'filtration_stages', 'filter_stages', 'Filterstufen', 'Filtrationsstufen', 'Stufen'] as $key) {
            if ($out = self::numbers((string) SpecLabels::value($p->specs[$key] ?? null))) {
                return $out;
            }
        }

        return preg_match('/\b(\d{1,2})[- ]?(?:stufig|stage\b|filterstufen)/iu', $p->name.' | '.$p->summary, $m) && $m[1] >= 1 && $m[1] <= 20 ? [(int) $m[1]] : [];
    }

    /** "5 (PP 5 µm, …)" => 5, "5–7" => 5, 6, 7, "MONO: 1; DUO: 2" => 1, 2; a list of parts ("2 Vorfilter + 2 Membranen") => nothing */
    private static function numbers(string $value): array
    {
        do {
            $value = preg_replace('/\([^()]*\)/u', ' ', $value, -1, $n);
        } while ($n);
        if (str_contains($value, '+')) {
            return [];
        }
        $value = preg_replace('/\d+[- ]?in[- ]?\d+|\d+[.,]\d+|\d+\s*(?:µm|mikron|gpd|l\b|liter|zoll|")/iu', ' ', $value);
        $value = preg_replace_callback('/(\d+)\s*(?:–|-|bis)\s*(\d+)/u', fn ($m) => $m[2] > $m[1] && $m[2] <= 20 ? implode(' ', range((int) $m[1], (int) $m[2])) : $m[0], $value);
        preg_match_all('/(?<![\pL\d])\d{1,2}(?![\pL\d])/u', $value, $m);

        return array_values(array_unique(array_filter(array_map('intval', $m[0]), fn ($n) => $n >= 1 && $n <= 20)));
    }

    /** Adds minerals to the water. Mixing in raw water, a spare cartridge of another kind or an optional stage does not count. */
    private static function minerals(Product $p): bool
    {
        if (($checked = Removal::checked($p, 'minerals')) !== null) {
            return $checked;
        }
        foreach ($p->specs ?? [] as $key => $value) {
            if (! preg_match('/^(?:remineralization(?:_stages)?|(?:re)?mineralisierung(?:sregler)?|mineralien)$/iu', (string) $key)) {
                continue;
            }
            $value = SpecLabels::value($value);
            if ($value !== null) {
                return ! preg_match('/^(?:nein|no\b|nicht|ohne|keine|optional|0$|false)|regler|einstellbar|regulier/iu', $value) && ! Removal::optional($value);
            }
        }
        $stages = collect($p->specs ?? [])->only(['Technologie', 'technology', 'Filterstufen', 'filtration_stages'])->filter(fn ($v) => is_scalar($v))->map(fn ($v) => (string) $v);

        return $p->replacementFilters->map(fn ($f) => $f->filter_type.' '.$f->name)->concat($stages)
            ->contains(fn ($part) => preg_match('/mineralis|mineralfilter|remineral|mineralkartusche/iu', $part) && ! preg_match('/keine|ohne|niedrigere|nicht|je nach/iu', $part) && ! Removal::optional($part));
    }

    /** @param bool $builtIn without optional parts and cartridges */
    private static function text(Product $p, bool $builtIn = false): string
    {
        $keep = fn (string $part) => ! $builtIn || ! Removal::optional($part);
        $specs = collect($p->specs ?? [])->filter(fn ($v) => is_scalar($v))
            ->map(fn ($v, $k) => $k.': '.(is_bool($v) ? ($v ? 'ja' : 'nein') : $v))->filter($keep)->implode(' | ');

        return implode(' | ', [$p->name, $p->category_label, $p->summary, $specs, $p->replacementFilters->map(fn ($f) => $f->filter_type.' '.$f->name)->filter($keep)->implode(' | ')]);
    }
}
