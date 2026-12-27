<?php

namespace App\Support;

use App\Models\Product;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

/**
 * Reference of water contaminants: /schadstoffe and /schadstoffe/{key}. Texts live in resources/data/contaminants/{group}.php:
 *
 *   symbol, aliases (further search words)
 *   limits   list of [kind, value, unit, from, until, note => [de, en]]; kind: key of KINDS, value: number in `unit`. The first
 *            one in force today is the main value; `from`/`until` (first day / first day no longer valid) switch by themselves.
 *   methods  one letter per entry of METHODS: s(trong), p(artly), n(ot suitable)
 *   devices  key: substance of Removal, wide: broader substance of Removal, tech: technologies of Removal; null: no devices shown
 *   link     landing page of the matching category, filter: catalogue filter (CatalogFilters), article: guide, sources, related
 *   de, en   name, title, h1 (both optional), short, lead (also the description for search engines), source, health, filter, act, faq
 */
class Contaminants
{
    /** Day on which all limits were last compared with their sources. */
    public const CHECKED = '2026-12-27';

    /** Devices shown on a page. */
    public const CARDS = 8;

    /** file => [de, en] */
    public const GROUPS = [
        'metals' => ['Metalle', 'Metals'],
        'salts' => ['Kalk, Salze und Dünger', 'Hardness, salts and fertiliser'],
        'organic' => ['Chemikalien und Rückstände', 'Chemicals and residues'],
        'disinfection' => ['Chlor und Nebenprodukte', 'Chlorine and by-products'],
        'germs' => ['Keime', 'Germs'],
        'particles' => ['Partikel, Strahlung, Geschmack', 'Particles, radiation, taste'],
    ];

    /** key => [de, en, guide article] in the order of `methods` */
    public const METHODS = [
        'ro' => ['Umkehrosmose', 'Reverse osmosis', 'reverse-osmosis'],
        'carbon' => ['Aktivkohle', 'Activated carbon', 'activated-carbon'],
        'softener' => ['Enthärter', 'Softener', 'ion-exchange'],
        'uf' => ['Ultrafiltration', 'Ultrafiltration', 'ultrafiltration'],
        'uv' => ['UV-Licht', 'UV light', 'uv-c-water'],
        'boil' => ['Abkochen', 'Boiling', null],
    ];

    /** letter of `methods` => [de, en] */
    public const LEVELS = [
        's' => ['wirkt gut', 'works well'],
        'p' => ['wirkt teilweise', 'works in part'],
        'n' => ['nicht geeignet', 'not suitable'],
    ];

    /** kind of a limit => [de, en] */
    public const KINDS = [
        'law' => ['Grenzwert der Trinkwasserverordnung', 'Limit in the German drinking water ordinance'],
        'indicator' => ['Grenzwert der Trinkwasserverordnung (Indikator)', 'Limit in the German drinking water ordinance (indicator)'],
        'action' => ['Technischer Maßnahmenwert der Trinkwasserverordnung', 'Technical action value in the German drinking water ordinance'],
        'param' => ['Parameterwert der Trinkwasserverordnung', 'Parameter value in the German drinking water ordinance'],
        'ref' => ['Referenzwert der Trinkwasserverordnung', 'Reference value in the German drinking water ordinance'],
        'text' => ['Anforderung der Trinkwasserverordnung', 'Requirement of the German drinking water ordinance'],
        'max' => ['Höchstwert der Liste zulässiger Aufbereitungsstoffe', 'Maximum in the German list of treatment substances'],
        'uba' => ['Leitwert des Umweltbundesamts', 'Guide value of the German Environment Agency'],
        'gow' => ['Orientierungswert des Umweltbundesamts', 'Orientation value of the German Environment Agency'],
        'eu' => ['Leitwert der EU-Beobachtungsliste', 'Guidance value of the EU watch list'],
        'who' => ['Richtwert der WHO', 'Guideline value of the WHO'],
        'epa' => ['Grenzwert der US-Umweltbehörde EPA', 'Limit of the US Environmental Protection Agency'],
    ];

    /** Who set a value that is not from the ordinance, shown behind it where the full label has no room. */
    private const ORIGIN = ['uba' => 'UBA', 'gow' => 'UBA', 'eu' => 'EU', 'who' => 'WHO', 'epa' => 'US EPA'];

    private const UBA = 'https://www.umweltbundesamt.de/';

    private const LAW = 'https://www.gesetze-im-internet.de/trinkwv_2023/';

    private const WHO = 'https://cdn.who.int/media/docs/default-source/wash-documents/water-safety-and-quality/chemical-fact-sheets-2022/';

    /** key => [de, en, url] */
    public const SOURCES = [
        'anlage1' => ['Trinkwasserverordnung, Anlage 1: Mikrobiologische Parameter', 'German drinking water ordinance, annex 1: microbiological parameters', self::LAW.'anlage_1.html'],
        'anlage2' => ['Trinkwasserverordnung, Anlage 2: Chemische Parameter', 'German drinking water ordinance, annex 2: chemical parameters', self::LAW.'anlage_2.html'],
        'anlage3' => ['Trinkwasserverordnung, Anlage 3: Indikatorparameter', 'German drinking water ordinance, annex 3: indicator parameters', self::LAW.'anlage_3.html'],
        'anlage4' => ['Trinkwasserverordnung, Anlage 4: Radioaktive Stoffe', 'German drinking water ordinance, annex 4: radioactive substances', self::LAW.'anlage_4.html'],
        'p17' => ['Trinkwasserverordnung, § 17: Bleileitungen', 'German drinking water ordinance, section 17: lead pipes', self::LAW.'__17.html'],
        'p20' => ['Trinkwasserverordnung, § 20: Liste zulässiger Aufbereitungsstoffe', 'German drinking water ordinance, section 20: list of treatment substances', self::LAW.'__20.html'],
        'phosphat-liste' => ['WVV: Aufbereitungsstoffe und Höchstmengen (Stand 2025)', 'WVV: treatment substances and maximum amounts (2025, in German)', 'https://www.wvv.de/media-wvv/dokumente-tarifrechner/2025_informationen_ueber_aufbereitungsstoffe_und_desinfektionsverfahren.pdf'],
        'uba-pipes' => ['Umweltbundesamt: Trinkwasser verteilen', 'German Environment Agency: distributing drinking water (in German)', self::UBA.'themen/wasser/trinkwasser/trinkwasser-verteilen'],
        'uba-leitwert' => ['Umweltbundesamt: Liste der Trinkwasserleitwerte, März 2026', 'German Environment Agency: list of guide values, March 2026 (in German)', self::UBA.'system/files/document/Trinkwasserleitwertliste-20260313.pdf'],
        'uba-gow' => ['Umweltbundesamt: Liste der gesundheitlichen Orientierungswerte, März 2026', 'German Environment Agency: list of health orientation values, March 2026 (in German)', self::UBA.'system/files/document/GOW-Liste-20260313.pdf'],
        'uba-gow-page' => ['Umweltbundesamt: Gesundheitlicher Orientierungswert', 'German Environment Agency: health orientation value (in German)', self::UBA.'themen/wasser/trinkwasser/trinkwasserqualitaet/toxikologie-des-trinkwassers/gesundheitlicher-orientierungswert-gow'],
        'who' => ['WHO: Guidelines for drinking-water quality', 'WHO: Guidelines for drinking-water quality', 'https://www.who.int/publications/i/item/9789240045064'],
        'who-barium' => ['WHO: Barium in drinking-water', 'WHO: Barium in drinking-water', self::WHO.'barium-fact-sheet-2022.pdf'],
        'who-silver' => ['WHO: Silver in drinking-water', 'WHO: Silver in drinking-water', self::WHO.'silver-fact-sheet-2022.pdf'],
        'who-chlorine' => ['WHO: Chlorine in drinking-water', 'WHO: Chlorine in drinking-water', self::WHO.'chlorine-fact-sheet-2022.pdf'],
        'who-asbestos' => ['WHO: Asbestos in drinking-water', 'WHO: Asbestos in drinking-water', self::WHO.'asbestos-fact-sheet-2022.pdf'],
        'eu-watch' => ['WEKA: EU-Beobachtungsliste für Trinkwasser', 'WEKA: EU watch list for drinking water (in German)', 'https://www.weka.de/umweltschutz/trinkwasserrichtlinie-endokrine-disruptoren/'],
        'epa-pou' => ['US EPA: Point-of-use treatment options (Filterverfahren im Haushalt)', 'US EPA: Point-of-use or point-of-entry treatment options', 'https://www.epa.gov/sites/production/files/2015-04/documents/epa815r06010.pdf'],
        'epa-guide' => ['US EPA: Guide to selecting water treatment systems', 'US EPA: Guide to selecting water treatment systems', 'https://www.epa.gov/system/files/documents/2024-11/ws-products-home-water-treatment-guide_508.pdf'],
        'thallium-ua' => ['Untersuchungsämter Baden-Württemberg: Thallium in einem Trinkwasserbrunnen', 'Baden-Württemberg state laboratories: thallium in a drinking water well (in German)', 'https://www.ua-bw.de/pub/beitrag.asp?subid=0&Thema_ID=2&ID=1509&Pdf=No'],
        'strontium-gw' => ['Gelsenwasser: Überschreitung des Leitwerts für Strontium', 'Gelsenwasser: guide value for strontium exceeded (in German)', 'https://www.gelsenwasser.de/news/ueberschreitung-leitwert-fuer-strontium'],
        'vz-filter' => ['Verbraucherzentrale: Wasserfilter aus hygienischer Sicht', 'German consumer advice centre: water filters and hygiene (in German)', 'https://www.verbraucherzentrale.de/wissen/umwelt-haushalt/wasser/wasserfilter-sind-sie-aus-hygienischer-sicht-notwendig-5534'],
        'wrmg' => ['Wasch- und Reinigungsmittelgesetz, § 9: Härtebereiche', 'German detergents act, section 9: hardness ranges', 'https://www.gesetze-im-internet.de/wrmg/__9.html'],
    ];

    /** substance of Removal => page, for the table of a device */
    public const REMOVAL_PAGES = [
        'hardness' => 'kalk', 'pfas' => 'pfas', 'nitrate' => 'nitrat', 'lead' => 'blei', 'chlorine' => 'chlor', 'bacteria' => 'bakterien', 'viruses' => 'viren',
        'microplastics' => 'mikroplastik', 'pesticides' => 'pestizide', 'pharma' => 'medikamente', 'fluoride' => 'fluorid', 'arsenic' => 'arsen', 'sediment' => 'rost-schwebstoffe',
    ];

    private static ?array $all = null;

    /** @return array<string, array> key => definition with `group` */
    public static function all(): array
    {
        return self::$all ??= collect(self::GROUPS)->flatMap(fn ($g, $group) => array_map(fn ($c) => $c + ['group' => $group], require resource_path("data/contaminants/$group.php")))->all();
    }

    public static function find(string $key): ?array
    {
        return self::all()[$key] ?? null;
    }

    public static function url(string $key): string
    {
        return '/schadstoffe/'.$key;
    }

    /** Texts in the language of the page. */
    public static function text(string $key): array
    {
        $en = app()->getLocale() === 'en';
        $text = self::all()[$key][$en ? 'en' : 'de'];
        $main = self::limits($key)[0]['kind'] ?? null;
        $value = in_array($main, ['law', 'indicator'], true) ? ['Grenzwert', 'limit'] : ($main ? ['Werte', 'values'] : ['Risiko', 'risks']);

        return $text + ['h1' => $text['name'].($en ? ' in drinking water' : ' im Trinkwasser'),
            'title' => $en ? "{$text['name']} in drinking water: {$value[1]}, sources, filters" : "{$text['name']} im Trinkwasser: {$value[0]}, Herkunft, Filter"];
    }

    /**
     * Limits that apply today or later, those in force first.
     *
     * @return list<array{kind:string,label:string,value:string,exact:?string,note:?string,from:?Carbon,until:?Carbon,mg:?float}>
     */
    public static function limits(string $key): array
    {
        $i = app()->getLocale() === 'en' ? 1 : 0;
        $out = [];
        foreach (self::all()[$key]['limits'] as $l) {
            $from = isset($l['from']) ? Carbon::parse($l['from']) : null;
            $until = isset($l['until']) ? Carbon::parse($l['until']) : null;
            if ($until && $until->lte(today())) {
                continue;
            }
            [$kind, $value, $unit] = $l;
            $out[] = ['kind' => $kind, 'label' => self::KINDS[$kind][$i], 'note' => $l['note'][$i] ?? null, 'from' => $from?->isFuture() ? $from : null, 'until' => $until, 'mg' => $unit === 'mg/l' ? (float) $value : null]
                + self::format($i && isset($l['en']) ? $l['en'] : $value, $unit, $i === 1);
        }
        usort($out, fn ($a, $b) => ($a['from'] !== null) <=> ($b['from'] !== null));

        return $out;
    }

    /** The main value in a few words: "10 µg/l", "1,3 mg/l (WHO)" or "kein Grenzwert". */
    public static function shortLimit(string $key): string
    {
        if (! $l = self::limits($key)[0] ?? null) {
            return app()->getLocale() === 'en' ? 'no limit' : 'kein Grenzwert';
        }

        return $l['value'].(isset(self::ORIGIN[$l['kind']]) ? ' ('.self::ORIGIN[$l['kind']].')' : '');
    }

    /** "0.010", "mg/l" => value "10 µg/l", exact "0,010 mg/l" */
    private static function format(string $value, string $unit, bool $en): array
    {
        $number = fn (string $v) => $en ? $v : str_replace('.', ',', $v);
        $short = null;
        if ($unit === 'mg/l' && (float) $value < 0.1) {
            [$factor, $small] = (float) $value < 0.00001 ? [1000000, 'ng/l'] : [1000, 'µg/l'];
            $short = $number((string) round((float) $value * $factor, 3)).' '.$small;
        }
        $exact = trim((is_numeric($value) ? $number($value) : $value).' '.($en ? str_replace('pro ', 'per ', $unit) : $unit));

        return ['value' => $short ?? $exact, 'exact' => $short ? $exact : null];
    }

    /** @return array<string, string> key of METHODS => s, p or n */
    public static function methods(string $key): array
    {
        return array_combine(array_keys(self::METHODS), str_split(self::all()[$key]['methods']));
    }

    /** Values for the check of an own measurement: key => [name, limit in mg/l, label] */
    public static function checkable(?string $only = null): array
    {
        $out = [];
        foreach ($only ? [$only] : array_keys(self::all()) as $key) {
            $limit = self::limits($key)[0] ?? null;
            if ($limit && $limit['mg'] && ! $limit['from'] && ! in_array($limit['kind'], ['eu', 'gow'], true)) {
                $out[$key] = [self::text($key)['name'], $limit['mg'], $limit['label'].': '.$limit['value'].($limit['note'] ? ' ('.$limit['note'].')' : ''), self::url($key)];
            }
        }

        return $out;
    }

    /**
     * Devices against a contaminant, best evidence first and brands mixed.
     * state: rate (percentage of the manufacturer), named (named by the manufacturer), typical (what the technology is made for),
     * wide (only the broader group is named), tech (suitable technology, no statement of the manufacturer).
     *
     * @return array{stated:int,total:int,devices:list<array{id:int,state:string,rate:?string}>}
     */
    public static function devices(string $key): array
    {
        $rule = self::all()[$key]['devices'] ?? null;
        if (! $rule) {
            return ['stated' => 0, 'total' => 0, 'devices' => []];
        }

        return Cache::remember("contaminants.devices.$key.".md5(json_encode($rule)).'.'.CatalogVersion::get(), 86400, function () use ($rule) {
            $main = $rule['key'] ?? '';
            $wide = $rule['wide'] ?? '';
            $shower = in_array($main, ['chlorine', 'hardness'], true);
            $rank = ['rate' => 0, 'named' => 1, 'typical' => 2, 'wide' => 2, 'tech' => 3];
            $found = [];
            foreach (self::index() as $id => $d) {
                [$rates, $named, $refuted] = $d['claims'];
                $state = match (true) {
                    ! $shower && $d['shower'] => null,
                    isset($rates[$main]) => 'rate',
                    in_array($main, $named, true) => 'named',
                    in_array($main, $refuted, true) => null,
                    in_array($main, $d['reduced'], true) => 'typical',
                    isset($rates[$wide]) || in_array($wide, $named, true) => 'wide',
                    (bool) array_intersect($rule['tech'] ?? [], $d['tech']) => 'tech',
                    default => null,
                };
                if ($state) {
                    $found[] = ['id' => $id, 'state' => $state, 'rate' => $rates[$main] ?? null, 'rank' => $rank[$state], 'brand' => $d['brand'], 'score' => $d['score']];
                }
            }
            $seen = [];
            $sorted = collect($found)->sortBy([['rank', 'asc'], ['score', 'desc'], ['id', 'asc']])->map(function ($d) use (&$seen) {
                $d['round'] = $seen[$d['brand']] = ($seen[$d['brand']] ?? -1) + 1;

                return $d;
            })->sortBy([['rank', 'asc'], ['round', 'asc'], ['score', 'desc'], ['id', 'asc']]);

            return ['stated' => $sorted->whereIn('state', ['rate', 'named'])->count(), 'total' => $sorted->count(),
                'devices' => $sorted->take(self::CARDS)->map(fn ($d) => ['id' => $d['id'], 'state' => $d['state'], 'rate' => $d['rate']])->values()->all()];
        });
    }

    /** @return array<int, array> confirmed device => what is known about its filtration */
    private static function index(): array
    {
        return Cache::remember('contaminants.index.'.CatalogVersion::get(), 86400, fn () => Product::confirmed()->with(['category', 'replacementFilters'])->get()
            ->reject(fn (Product $p) => in_array($p->category?->slug, ['components', 'hydrogen-bottles'], true))
            ->mapWithKeys(fn (Product $p) => [$p->id => [
                'claims' => Removal::claims($p), 'reduced' => Removal::reduced($p), 'tech' => Removal::technologies($p), 'brand' => mb_strtolower((string) $p->brand_name),
                'shower' => (bool) preg_match('/dusch|shower/iu', $p->name.' '.$p->category_label), 'score' => CategoryPages::completeness($p) - ($p->category?->slug === 'commercial' ? 3 : 0),
            ]])->all());
    }

    /** @return Collection<int, Product> id => device, for the cards of devices() */
    public static function products(array $devices): Collection
    {
        return Product::with(['brand', 'category'])->whereIn('id', array_column($devices, 'id'))->get()->keyBy('id');
    }

    /** Contaminants whose name or further search word starts with one of the words of a search. @return list<string> */
    public static function search(string $query): array
    {
        $words = array_filter(preg_split('/[^\pL\pN]+/u', mb_strtolower($query)), fn ($w) => mb_strlen($w) >= 3 && ! in_array($w, ['und', 'and'], true));
        $hits = [];
        foreach (self::all() as $key => $c) {
            $names = preg_split('/[^\pL\pN]+/u', mb_strtolower($c['de']['name'].' '.$c['en']['name'].' '.($c['aliases'] ?? '')), -1, PREG_SPLIT_NO_EMPTY);
            $hits[$key] = count(array_filter($words, fn ($w) => array_filter($names, fn ($n) => mb_strlen($n) >= 3 && (str_starts_with($n, $w) || $n === rtrim($w, 'es')))));
        }
        arsort($hits);

        return array_slice(array_keys(array_filter($hits)), 0, 3);
    }

    /** Links from a guide to the contaminants it is about, for the end of the article. */
    public static function articleBlock(string $slug): string
    {
        $method = array_search($slug, array_map(fn ($m) => $m[2], self::METHODS), true);
        $keys = array_keys(array_filter(self::all(), fn ($c, $key) => ($c['article'] ?? null) === $slug || ($method && self::methods($key)[$method] === 's'), ARRAY_FILTER_USE_BOTH));

        return $keys ? view('contaminants.article-block', ['keys' => $keys, 'method' => $method ?: null])->render() : '';
    }
}
