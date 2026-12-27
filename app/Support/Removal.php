<?php

namespace App\Support;

use App\Models\Product;

/**
 * What a device takes out of the water. Percentages only as published by the manufacturer; without one the row says
 * what the filter technology typically does, marked as such.
 */
class Removal
{
    /** key => [de, en, always shown] */
    public const SUBSTANCES = [
        'hardness' => ['Kalk (Wasserhärte)', 'Limescale (hardness)', true],
        'pfas' => ['PFAS', 'PFAS', true],
        'nitrate' => ['Nitrat', 'Nitrate', true],
        'lead' => ['Blei', 'Lead', true],
        'chlorine' => ['Chlor', 'Chlorine', true],
        'bacteria' => ['Bakterien', 'Bacteria', true],
        'viruses' => ['Viren', 'Viruses', false],
        'heavy_metals' => ['Schwermetalle', 'Heavy metals', false],
        'microplastics' => ['Mikroplastik', 'Microplastics', false],
        'pesticides' => ['Pestizide', 'Pesticides', false],
        'pharma' => ['Medikamentenrückstände', 'Drug residues', false],
        'fluoride' => ['Fluorid', 'Fluoride', false],
        'arsenic' => ['Arsen', 'Arsenic', false],
        'sediment' => ['Rost und Sediment', 'Rust and sediment', false],
    ];

    /** technology => [de, en, substances largely reduced, substances partly reduced] */
    private const TECHNOLOGIES = [
        'ro' => ['Umkehrosmose', 'reverse osmosis', ['hardness', 'pfas', 'nitrate', 'lead'], []],
        'softener' => ['Ionenaustausch', 'ion exchange', ['hardness'], []],
        'uf' => ['Ultrafiltration', 'ultrafiltration', ['bacteria'], []],
        'carbon' => ['Aktivkohle', 'activated carbon', ['chlorine'], ['pfas', 'lead']],
        'uv' => ['UV-Desinfektion', 'UV disinfection', ['bacteria'], []],
    ];

    /** @var array<string, array<string, bool|string>>|null */
    private static ?array $checks = null;

    /** @return list<string> */
    public static function technologies(Product $p): array
    {
        $category = $p->category?->slug;
        if ($category === 'water-softeners' || ($category === 'commercial' && $p->category_label === 'Water Softener')) {
            return ['softener'];
        }
        $parts = collect($p->specs ?? [])->filter(fn ($v) => is_scalar($v) && ! preg_match('/^(nein|no|—|-|false|0|)$/iu', trim((string) $v)) && $v !== false)
            ->map(fn ($v, $k) => $k.' '.SpecLabels::label((string) $k).' '.(is_bool($v) ? '' : $v))->prepend($p->category_label)->prepend($p->name);
        // only what is built in: not an optional part, not a spare cartridge that fits as well
        $builtIn = mb_strtolower($parts->reject(fn ($part) => self::optional((string) $part))->implode(' | '));
        $filters = mb_strtolower($p->replacementFilters->map(fn ($f) => $f->filter_type.' '.$f->name)->reject(fn ($part) => self::optional($part))->implode(' | '));
        $out = [];
        if (in_array($category, ['under-sink-ro', 'direct-flow-ro', 'countertop-ro'], true)
            || preg_match('/umkehrosmose|reverse osmosis|osmose inverse|osmosi inversa|ósmosis inversa|ro-membran|osmoseanlage|osmoseur/u',
                implode(' | ', preg_grep('/keine |ohne |nicht |: nein|\boder\b|vorbehandlung|kompatib/u', explode(' | ', $builtIn), PREG_GREP_INVERT)))) {
            $out[] = 'ro';
        }
        if (preg_match('/ultrafilt|\buf\b|hohlfaser|hollow fib/u', $builtIn)) {
            $out[] = 'uf';
        }
        if (preg_match('/aktivkohle|activated carbon|charbon actif|carbon block|kokoskohle|\bcto\b|\bgac\b/u', $builtIn.' | '.$filters)) {
            $out[] = 'carbon';
        }
        // a UV steriliser for the water. The UV light that many dispensers have against germs in their own tank or outlet does not count.
        if (preg_match('/^uv[- ](?:disinfection|water|steril)/iu', (string) $p->category_label)
            || ($category === 'whole-house' && preg_match('/\+ ?uv\b/iu', $p->name.' '.$p->category_label))) {
            $out[] = 'uv';
        }

        return $out;
    }

    /** A part or cartridge that is not in the device as sold. */
    public static function optional(string $part): bool
    {
        return (bool) preg_match('/option|zubehör|nicht im lieferumfang|erhältlich|nachrüst|nach wahl|wählbar|wahlweise|alternativ/iu', $part);
    }

    /**
     * Result of the comparison by hand with the manufacturer's page; besides the substances also `minerals` (adds minerals)
     * and `scale` (protects from limescale, the hardness stays). null: not compared.
     */
    public static function checked(Product $p, string $key): ?bool
    {
        $value = self::checks()[$p->slug][$key] ?? null;

        return $value === null ? null : $value !== false;
    }

    /** @return array<string, array<string, bool|string>> */
    private static function checks(): array
    {
        return self::$checks ??= json_decode((string) file_get_contents(database_path('data/removal-checks.json')), true) ?: [];
    }

    /**
     * @return list<array{key:string,de:string,en:string,value_de:string,value_en:string,state:string}> state: rate, named, typical, unknown
     */
    public static function rows(Product $p): array
    {
        if (in_array($p->category?->slug, ['components', 'hydrogen-bottles'], true)) {
            return [];
        }
        [$rates, $named, $refuted] = self::statements($p);
        $technologies = self::technologies($p);
        $softener = $technologies === ['softener'];
        $out = [];
        foreach (self::SUBSTANCES as $key => [$de, $en, $always]) {
            $row = ['key' => $key, 'de' => $de, 'en' => $en];
            if (isset($rates[$key])) {
                $out[] = $row + ['value_de' => $rates[$key], 'value_en' => self::english($rates[$key]), 'state' => 'rate'];

                continue;
            }
            if (in_array($key, $named, true)) {
                $out[] = $row + ['value_de' => 'wird laut Hersteller reduziert, ohne Prozentangabe', 'value_en' => 'reduced according to the manufacturer, no percentage given', 'state' => 'named'];

                continue;
            }
            if (! $always || ($softener && $key !== 'hardness')) {
                continue;
            }
            $typical = null;
            foreach ([2 => ['wird typischerweise stark reduziert', 'typically reduced strongly'], 3 => ['wird typischerweise teilweise reduziert', 'typically reduced in part']] as $i => [$vde, $ven]) {
                foreach ($technologies as $t) {
                    if ($typical === null && ! in_array($key, $refuted, true) && in_array($key, self::TECHNOLOGIES[$t][$i], true)) {
                        $typical = ['value_de' => $vde.' ('.self::TECHNOLOGIES[$t][0].')', 'value_en' => $ven.' ('.self::TECHNOLOGIES[$t][1].')', 'state' => 'typical'];
                    }
                }
            }
            $out[] = $row + ($typical ?? ['value_de' => 'keine Herstellerangabe', 'value_en' => 'no manufacturer information', 'state' => 'unknown']);
        }
        // a table without a single statement helps nobody
        return array_filter($out, fn ($r) => $r['state'] !== 'unknown') ? $out : [];
    }

    /**
     * Substances the manufacturer says the device reduces, plus those its technology largely reduces.
     *
     * @return list<string>
     */
    public static function reduced(Product $p): array
    {
        if (in_array($p->category?->slug, ['components', 'hydrogen-bottles'], true)) {
            return [];
        }
        [$rates, $named, $refuted] = self::statements($p);
        $typical = array_merge([], ...array_map(fn ($t) => self::TECHNOLOGIES[$t][2], self::technologies($p)));

        return array_values(array_unique([...array_keys($rates), ...$named, ...array_diff($typical, $refuted)]));
    }

    /**
     * What the manufacturer says about the device as sold, for the pages about single contaminants.
     *
     * @return array{array<string,string>, list<string>, list<string>} rates, named without a rate, refuted
     */
    public static function claims(Product $p): array
    {
        return in_array($p->category?->slug, ['components', 'hydrogen-bottles'], true) ? [[], [], []] : self::statements($p);
    }

    /**
     * Manufacturer statements of the card, corrected by database/data/removal-checks.json: statements compared by hand with
     * the manufacturer's page. false: the page does not say so, or not for the device as sold. A percentage entered in the
     * card always counts.
     *
     * @return array{array<string,string>, list<string>, list<string>} rates, named without a rate, refuted
     */
    private static function statements(Product $p): array
    {
        $rates = array_filter((array) ($p->care['removes'] ?? []), 'is_string');
        $named = (array) ($p->care['removes_named'] ?? []);
        $checks = array_diff_key(array_intersect_key(self::checks()[$p->slug] ?? [], self::SUBSTANCES), $rates);
        $refuted = array_keys($checks, false, true);

        return [$rates + array_filter($checks, 'is_string'), array_values(array_unique([...array_diff($named, $refuted), ...array_keys($checks, true, true)])), $refuted];
    }

    private static function english(string $value): string
    {
        return preg_replace('/(?<=\d),(?=\d)/', '.', str_replace(['bis zu', 'ca.'], ['up to', 'approx.'], $value));
    }
}
