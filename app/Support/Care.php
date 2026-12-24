<?php

namespace App\Support;

use App\Models\Product;

/** Videos, warranty, spare part supply and customer service of a product. */
class Care
{
    /** type => [de, en] */
    public const VIDEO_TYPES = [
        'installation' => ['Einbau', 'Installation'],
        'filter_change' => ['Filterwechsel', 'Filter change'],
        'use' => ['Bedienung und Pflege', 'Use and care'],
    ];

    /** @return list<array{url:string,title:string,de:string,en:string}> */
    public static function videos(Product $p): array
    {
        $out = [];
        foreach ((array) ($p->care['videos'] ?? []) as $v) {
            if (is_array($v) && preg_match('#^https?://#i', (string) ($v['url'] ?? ''))) {
                [$de, $en] = self::VIDEO_TYPES[$v['type'] ?? ''] ?? ['Video', 'Video'];
                $out[] = ['url' => $v['url'], 'title' => trim((string) ($v['title'] ?? '')) ?: $de, 'de' => $de, 'en' => $en];
            }
        }

        return $out;
    }

    public static function warranty(Product $p): ?string
    {
        $value = Suitability::spec($p, '/^warranty\b|^garantie\b|^grundgarantie|^gewährleistung/') ?? $p->care['warranty'] ?? self::fact($p, 'warranty');

        return $value !== null && preg_match('/^\d{1,2}$/', $value) ? $value.($value === '1' ? ' Jahr' : ' Jahre') : $value;
    }

    /** How long spare parts are supplied. */
    public static function supply(Product $p): ?string
    {
        if (! empty($p->care['spare_parts'])) {
            return (string) $p->care['spare_parts'];
        }

        return preg_match('/\d+ Jahre Ersatzteil(?:garantie|versorgung|verfügbarkeit)/u', (string) self::warranty($p), $m) ? $m[0] : null;
    }

    /** @return array{url?:string,phone?:string,email?:string} */
    public static function service(Product $p): array
    {
        $s = (array) ($p->brand?->service ?? []);

        return array_filter([
            'url' => preg_match('#^https?://#i', (string) ($s['url'] ?? '')) ? $s['url'] : null,
            'phone' => preg_match('/^\+?[\d ()\/-]{6,24}$/', (string) ($s['phone'] ?? '')) ? $s['phone'] : null,
            'email' => filter_var($s['email'] ?? '', FILTER_VALIDATE_EMAIL) ?: null,
        ]);
    }

    public static function english(string $value): string
    {
        $value = preg_replace('/(?<=\d),(?=\d)/', '.', $value);

        return strtr($value, ['Jahre Ersatzteilgarantie' => 'years spare parts guarantee', 'Jahre Produktgarantie' => 'years product warranty', 'verlängerbar' => 'extendable',
            'erweiterbar' => 'extendable', 'Ersatzteile' => 'spare parts', 'Monate' => 'months', 'Jahre' => 'years', 'Jahr' => 'year', 'bis zu' => 'up to', 'auf das Edelstahlgehäuse' => 'on the stainless steel housing', ' bis ' => ' up to ',
            'auf das Gehäuse' => 'on the housing', 'bei Registrierung' => 'with registration', '(gesetzlich)' => '(statutory)', 'Ersatzkartuschen' => 'of replacement cartridges',
            'Ventil' => 'valve', 'Harztank' => 'resin tank', 'bei jährlicher Wartung' => 'with annual service']);
    }

    private static function fact(Product $p, string $field): ?string
    {
        foreach ((array) $p->documents as $d) {
            foreach ((array) ($d['facts'] ?? []) as $f) {
                if (($f['field'] ?? '') === $field && ! empty($f['value'])) {
                    return (string) $f['value'];
                }
            }
        }

        return null;
    }
}
