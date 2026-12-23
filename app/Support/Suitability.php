<?php

namespace App\Support;

use App\Models\Product;

/** "Does it fit my home?": household size, hardness, pressure, connection, socket and drain. */
class Suitability
{
    private const RO = ['under-sink-ro', 'direct-flow-ro', 'countertop-ro'];

    /**
     * Rows with value_de null are open questions to the manufacturer.
     *
     * @return list<array{field:string,de:string,en:string,value_de:?string,value_en:?string,typical:bool}>
     */
    public static function rows(Product $p): array
    {
        $category = $p->category?->slug;
        if (in_array($category, ['components', 'hydrogen-bottles'], true)) {
            return [];
        }
        $rows = [];
        $add = function (string $field, string $de, string $en, ?string $value, ?string $valueEn = null, bool $typical = false) use (&$rows) {
            $rows[] = ['field' => $field, 'de' => $de, 'en' => $en, 'value_de' => $value, 'value_en' => $valueEn ?? $value, 'typical' => $typical];
        };

        $persons = self::spec($p, '/haushaltsgr|personen|household/') ?? $p->care['persons'] ?? null;
        if ($persons !== null && ! preg_match('/person/iu', $persons)) {
            $persons .= ' Personen';
        }
        $add('persons', 'Haushaltsgröße', 'Household size', $persons, $persons === null ? null : self::english($persons));

        $hardness = self::spec($p, '/(rohwasser|wasser|eingangs|max\.? |maximale )h[äa]rte|maximum_hardness|härte (zulauf|eingang)/', '/ohne kalkschutz|reduktion|salze/');
        if ($hardness !== null || in_array($category, [...self::RO, 'commercial', 'water-softeners'], true)) {
            $add('hardness', 'Wasserhärte bis', 'Water hardness up to', $hardness);
        }

        $min = self::spec($p, '/minimum_inlet_pressure|min\.? ?eingangsdruck/');
        $max = self::spec($p, '/maximum_inlet_pressure|max\.? ?eingangsdruck/');
        // "2 bar" and "5 bar" => "2–5 bar"
        $range = preg_match('/^([\d.,]+)\s*(\pL+)$/u', (string) $min, $a) && preg_match('/^([\d.,]+)\s*(\pL+)$/u', (string) $max, $b) && mb_strtolower($a[2]) === mb_strtolower($b[2])
            ? $a[1].'–'.$b[1].' '.$a[2] : $min.' – '.$max;
        $pressure = $min !== null && $max !== null ? $range : (self::spec($p, '/^betriebsdruck|zulaufdruck|^druckbereich|^eingangsdruck|wasserdruck/')
            ?? ($min !== null ? 'mind. '.$min : ($max !== null ? 'max. '.$max : null)));
        if ($pressure !== null || ! in_array($category, ['countertop-ro', 'water-dispensers', 'water-ionizers'], true)) {
            $add('pressure', 'Wasserdruck', 'Water pressure', $pressure, $pressure === null ? null : self::english($pressure));
        }

        $connection = self::spec($p, '/^anschluss|wasseranschluss|^connection|anschlusstyp|notwendige anschl/', '/strom|elektro|co₂|filtergr/');
        if ($connection === null || preg_match('/^(tank|[\d.,–\s-]+bar)$/iu', $connection)) {
            $connection = self::spec($p, '/^installation\b|^montage|installation_type/');
        }
        $add('connection', 'Anschluss und Aufstellung', 'Connection and placement', $connection);

        self::socket($p, $category, $add);
        self::drain($p, $category, $add);

        return $rows;
    }

    private static function socket(Product $p, ?string $category, callable $add): void
    {
        $field = ['socket', 'Steckdose', 'Power socket'];
        $needs = self::spec($p, '/electricity_required|stromanschluss erforderlich|^strom\b|^stromversorgung|^elektroanschluss/');
        $volt = self::spec($p, '/^voltage|^spannung|^nennspannung/');
        if ($needs !== null && preg_match('/^(nein|no|nicht|ohne|keine)/iu', $needs)) {
            $add(...[...$field, 'nicht nötig', 'not needed']);
        } elseif ($volt !== null || ($needs !== null && preg_match('/^(ja|yes)/iu', $needs))) {
            $add(...[...$field, 'nötig'.($volt ? ' ('.$volt.')' : ''), 'needed'.($volt ? ' ('.$volt.')' : '')]);
        } elseif ($needs !== null) {
            $add(...[...$field, 'nötig ('.$needs.')', 'needed ('.$needs.')']);
        } elseif (in_array($category, ['direct-flow-ro', 'water-dispensers', 'kitchen-water-systems', 'water-ionizers', 'countertop-ro'], true)) {
            $add(...[...$field, 'bei dieser Bauart in der Regel nötig', 'usually needed for this type', true]);
        } else {
            $add(...[...$field, null]);
        }
    }

    private static function drain(Product $p, ?string $category, callable $add): void
    {
        $field = ['drain', 'Abfluss', 'Drain'];
        $install = mb_strtolower((string) (self::spec($p, '/^installation\b|^montage|installation_type|^anschluss/') ?? ''));
        $ratio = self::spec($p, '/pure_to_drain_ratio|wastewater_ratio|abwasserverh|reinwasser-abwasser|reinwasser\/abwasser/');
        if (in_array($category, ['under-sink-ro', 'direct-flow-ro'], true)) {
            $add(...[...$field, 'nötig, Umkehrosmose erzeugt Abwasser'.($ratio ? ' ('.$ratio.')' : ''), 'needed, reverse osmosis produces waste water'.($ratio ? ' ('.$ratio.')' : ''), true]);
        } elseif ($category === 'water-softeners') {
            $add(...[...$field, 'nötig für die Regeneration', 'needed for regeneration', true]);
        } elseif ($category === 'countertop-ro' && preg_match('/ohne festanschluss|ohne wasseranschluss|kein festwasser|ohne anschluss|installationsfrei/u', $install)) {
            $add(...[...$field, 'nicht nötig, Gerät mit eigenem Tank', 'not needed, device with its own tank']);
        } elseif ($category === 'drinking-water-filters' && ! array_intersect(['ro'], Removal::technologies($p))) {
            $add(...[...$field, 'nicht nötig, kein Abwasser', 'not needed, no waste water', true]);
        } else {
            $add(...[...$field, null]);
        }
    }

    /** First filled spec whose key or German label matches. */
    public static function spec(Product $p, string $pattern, ?string $not = null): ?string
    {
        foreach ($p->specs ?? [] as $key => $value) {
            $name = mb_strtolower((string) $key);
            $label = mb_strtolower(SpecLabels::label((string) $key));
            if (! preg_match($pattern.'u', $name) && ! preg_match($pattern.'u', $label)) {
                continue;
            }
            if ($not && preg_match($not.'u', $name.' '.$label)) {
                continue;
            }
            $text = SpecLabels::value($value);
            if ($text !== null && ! in_array(trim((string) $text), ['', '—', '-'], true)) {
                return trim((string) $text);
            }
        }

        return null;
    }

    private static function english(string $value): string
    {
        return preg_replace('/(?<=\d),(?=\d)/', '.', str_replace(['Personen', 'Person', 'bis ', 'über ', 'ab ', 'mind.'], ['people', 'person', 'up to ', 'more than ', 'from ', 'min.'], $value));
    }
}
