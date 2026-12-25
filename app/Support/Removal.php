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

    /** @return list<string> */
    public static function technologies(Product $p): array
    {
        $category = $p->category?->slug;
        if ($category === 'water-softeners') {
            return ['softener'];
        }
        $specs = collect($p->specs ?? [])->filter(fn ($v) => is_scalar($v) && ! preg_match('/^(nein|no|—|-|false|0|)$/iu', trim((string) $v)) && $v !== false)
            ->map(fn ($v, $k) => $k.' '.SpecLabels::label((string) $k).' '.(is_bool($v) ? '' : $v))->implode(' | ');
        $text = mb_strtolower($p->name.' | '.$p->category_label.' | '.$specs.' | '.$p->replacementFilters->map(fn ($f) => $f->filter_type.' '.$f->name)->implode(' | '));
        $out = [];
        if (in_array($category, ['under-sink-ro', 'direct-flow-ro', 'countertop-ro'], true)
            || preg_match('/umkehrosmose|reverse osmosis|osmose inverse|osmosi inversa|ósmosis inversa|ro-membran|osmoseanlage|osmoseur/u', $text)) {
            $out[] = 'ro';
        }
        if (preg_match('/ultrafilt|\buf\b|hohlfaser|hollow fib/u', $text)) {
            $out[] = 'uf';
        }
        if (preg_match('/aktivkohle|activated carbon|charbon actif|carbon block|kokoskohle|\bcto\b|\bgac\b/u', $text)) {
            $out[] = 'carbon';
        }
        if (preg_match('/\buv\b|uv-|uvc/u', $text)) {
            $out[] = 'uv';
        }

        return $out;
    }

    /**
     * @return list<array{de:string,en:string,value_de:string,value_en:string,state:string}> state: rate, named, typical, unknown
     */
    public static function rows(Product $p): array
    {
        if (in_array($p->category?->slug, ['components', 'hydrogen-bottles'], true)) {
            return [];
        }
        $rates = array_filter((array) ($p->care['removes'] ?? []), 'is_string');
        $named = (array) ($p->care['removes_named'] ?? []);
        $technologies = self::technologies($p);
        $softener = $technologies === ['softener'];
        $out = [];
        foreach (self::SUBSTANCES as $key => [$de, $en, $always]) {
            $row = ['de' => $de, 'en' => $en];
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
                    if ($typical === null && in_array($key, self::TECHNOLOGIES[$t][$i], true)) {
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
        $care = $p->care ?? [];
        $typical = array_merge([], ...array_map(fn ($t) => self::TECHNOLOGIES[$t][2], self::technologies($p)));

        return array_values(array_unique([...array_keys(array_filter((array) ($care['removes'] ?? []), 'is_string')), ...(array) ($care['removes_named'] ?? []), ...$typical]));
    }

    private static function english(string $value): string
    {
        return preg_replace('/(?<=\d),(?=\d)/', '.', str_replace(['bis zu', 'ca.'], ['up to', 'approx.'], $value));
    }
}
