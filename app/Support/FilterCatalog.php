<?php

namespace App\Support;

use App\Models\Product;
use App\Models\ReplacementFilter;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * Replacement filters and spare parts of all devices as one catalogue: /ersatzfilter.
 *
 * replacement_filters holds one row per device, so a cartridge that fits ten devices has ten rows. Here they become one
 * item with its devices and shops. The catalogue is small enough to be built once and kept in the cache.
 */
class FilterCatalog
{
    public const CACHE = 'filters.catalog';
    public const CACHE_LINKS = 'filters.links';

    public const PER_PAGE = 48;

    /** URL key => [German type of ReplacementFilter::TYPES, name de, name en, text de, text en] */
    public const TYPES = [
        'sedimentfilter' => ['Sedimentfilter', 'Sedimentfilter', 'Sediment filters',
            'Halten Sand, Rost und Schwebstoffe zurück und schützen die Stufen dahinter. Beim Nachkauf müssen Länge, Durchmesser und Anschluss passen; die Zahl in µm gibt die Filterfeinheit an.',
            'Hold back sand, rust and suspended particles and protect the stages behind them. Length, diameter and connection must match when you buy a new one; the number in µm is the filter rating.'],
        'aktivkohlefilter' => ['Aktivkohle', 'Aktivkohlefilter', 'Activated carbon filters',
            'Binden Chlor, Geruch, Geschmack und viele organische Stoffe. Die Kohle ist irgendwann gesättigt, das sieht man dem Filter nicht an. Deshalb zählt das Wechselintervall des Herstellers.',
            'Bind chlorine, odour, taste and many organic substances. The carbon is saturated at some point and you cannot see it. That is why the interval of the manufacturer matters.'],
        'kombifilter' => ['Kombifilter', 'Kombifilter', 'Combined filters',
            'Vereinen mehrere Stufen in einer Kartusche, meist Sediment und Aktivkohle. Sie haben oft einen eigenen Anschluss der Marke und passen dann nur in die genannten Geräte.',
            'Combine several stages in one cartridge, usually sediment and activated carbon. Many have a connection of their own brand and fit only the devices listed.'],
        'umkehrosmose-membranen' => ['RO-Membran', 'Umkehrosmose-Membranen', 'Reverse osmosis membranes',
            'Die Membran ist das Herz einer Osmoseanlage. Beim Ersatz zählen Bauform und Leistung in GPD; eine stärkere Membran braucht den passenden Durchflussbegrenzer.',
            'The membrane is the heart of a reverse osmosis system. Format and capacity in GPD matter when you replace it; a stronger membrane needs the matching flow restrictor.'],
        'filtersets' => ['Filterset', 'Filtersets', 'Filter sets',
            'Alle Kartuschen für einen Wechsel in einem Paket. Vergleichen Sie, welche Stufen enthalten sind: Die Membran gehört oft nicht dazu.',
            'All cartridges for one change in a single pack. Compare which stages are included: the membrane often is not.'],
        'mineralisierung' => ['Mineralisierung', 'Mineralisierungskartuschen', 'Remineralisation cartridges',
            'Geben dem Wasser nach der Umkehrosmose Mineralien zurück. Das Granulat löst sich langsam auf und wird dabei verbraucht.',
            'Return minerals to the water after reverse osmosis. The granulate dissolves slowly and is used up.'],
        'ultrafiltration' => ['Ultrafiltration', 'Ultrafiltrations-Membranen', 'Ultrafiltration membranes',
            'Feine Membranen gegen Partikel und Keime, ohne Strom und ohne Abwasser. Gelöste Salze und Kalk lassen sie durch.',
            'Fine membranes against particles and germs, without electricity and waste water. Dissolved salts and limescale pass through.'],
        'kalkschutz' => ['Kalkschutz', 'Kalkschutz-Kartuschen', 'Scale protection cartridges',
            'Verringern Ablagerungen in Kaffeemaschine, Boiler und Leitungen. Je härter das Wasser, desto früher ist die Kartusche verbraucht.',
            'Reduce deposits in coffee machines, boilers and pipes. The harder the water, the sooner the cartridge is used up.'],
        'ionenaustauscherharz' => ['Ionenaustauscherharz', 'Ionenaustauscherharz', 'Ion exchange resin',
            'Füllung von Enthärtern und Entsalzungspatronen. Im Enthärter wird das Harz mit Salz regeneriert und hält viele Jahre, Patronen ohne Regeneration sind nach Monaten verbraucht.',
            'Filling of softeners and demineralisation cartridges. In a softener the resin is regenerated with salt and lasts many years, cartridges without regeneration are used up after months.'],
        'regeneriersalz' => ['Salz', 'Regeneriersalz', 'Regeneration salt',
            'Verbrauchsmaterial für Wasserenthärter. Welche Form passt, steht in der Anleitung des Geräts.',
            'Consumable for water softeners. The manual of the device says which form fits.'],
        'harzreiniger' => ['Harzreiniger', 'Harzreiniger', 'Resin cleaners',
            'Reinigen und desinfizieren das Harzbett eines Enthärters. Nur Mittel verwenden, die der Hersteller für das Gerät nennt.',
            'Clean and disinfect the resin bed of a softener. Only use products the manufacturer names for the device.'],
        'uv-lampen' => ['UV-Lampe', 'UV-Lampen', 'UV lamps',
            'Die Leistung einer UV-Lampe lässt mit der Zeit nach, auch wenn sie noch leuchtet. Deshalb wird sie nach Betriebszeit gewechselt.',
            'The output of a UV lamp drops over time even while it still glows. That is why it is replaced by operating time.'],
        'duschfilter' => ['Duschfilter', 'Duschfilter-Kartuschen', 'Shower filter cartridges',
            'Ersatzkartuschen für Filter an der Dusche. Achten Sie auf das Modell der Halterung, die Kartuschen sind nicht genormt.',
            'Replacement cartridges for shower filters. Check the model of the housing, the cartridges are not standardised.'],
        'dichtungen' => ['Dichtung', 'Dichtungen', 'Seals',
            'O-Ringe und Dichtungssätze. Wer die Dichtung beim Filterwechsel gleich mit prüft, vermeidet Lecks.',
            'O-rings and seal kits. Checking the seal at every filter change prevents leaks.'],
        'gehaeuse' => ['Gehäuse', 'Filtergehäuse', 'Filter housings', 'Gehäuse, Deckel und Tassen für Kartuschen und Membranen.', 'Housings, caps and bowls for cartridges and membranes.'],
        'anschluesse' => ['Anschluss', 'Anschlüsse', 'Connections', 'Adapter, Schläuche und Verschraubungen für die Montage.', 'Adapters, hoses and fittings for installation.'],
        'ventile' => ['Ventil', 'Ventile', 'Valves', 'Absperr-, Magnet- und Rückschlagventile sowie Druckminderer.', 'Shut-off, solenoid and check valves and pressure reducers.'],
        'filterschluessel' => ['Schlüssel', 'Filterschlüssel', 'Filter wrenches', 'Schlüssel zum Öffnen der Filtergehäuse.', 'Wrenches for opening filter housings.'],
        'wasserhaehne' => ['Wasserhahn', 'Wasserhähne', 'Taps', 'Entnahmehähne für gefiltertes Wasser.', 'Taps for filtered water.'],
        'tanks' => ['Tank', 'Tanks', 'Tanks', 'Vorrats- und Drucktanks für Osmoseanlagen und Wasserspender.', 'Storage and pressure tanks for reverse osmosis systems and dispensers.'],
        'pumpen' => ['Pumpe', 'Pumpen', 'Pumps', 'Druckerhöhungs- und Dosierpumpen.', 'Booster and dosing pumps.'],
        'netzteile' => ['Netzteil', 'Netzteile', 'Power supplies', 'Netzteile für Geräte mit Pumpe oder Steuerung.', 'Power supplies for devices with a pump or controller.'],
        'reinigung' => ['Reinigung', 'Reinigung und Desinfektion', 'Cleaning and disinfection', 'Mittel und Sets zur Reinigung der Geräte.', 'Products and kits for cleaning the devices.'],
    ];

    /** @return array{items: array<string,array>, devices: array<string,array>, aliases: array<string,string>} */
    public static function all(): array
    {
        return Cache::rememberForever(self::CACHE, fn () => self::build());
    }

    public static function items(): Collection
    {
        return collect(self::all()['items']);
    }

    /** Address of the filter page of one row; null for rows that are not public. */
    public static function urlOf(ReplacementFilter $row): ?string
    {
        // own small cache entry: product pages need the links only
        $links = Cache::rememberForever(self::CACHE_LINKS, fn () => self::items()->flatMap(fn ($i) => array_fill_keys(array_map(fn ($id) => 'r'.$id, $i['rows']), $i['slug']))->all());

        return isset($links['r'.$row->id]) ? '/ersatzfilter/'.$links['r'.$row->id] : null;
    }

    public static function flush(): void
    {
        Cache::forget(self::CACHE);
        Cache::forget(self::CACHE_LINKS);
    }

    /** @return array<string, int> type key => number of items, only types in use, in the order of TYPES */
    public static function typeCounts(): array
    {
        $counts = self::items()->countBy('type');

        return array_filter(array_map(fn ($t) => $counts[$t[0]] ?? 0, self::TYPES));
    }

    public static function typeKey(?string $type): ?string
    {
        foreach (self::TYPES as $key => $t) {
            if ($t[0] === $type) {
                return $key;
            }
        }

        return null;
    }

    /** @return Collection<string, array{slug:string,name:string,devices:int,items:int}> brands with at least one item, by name */
    public static function brands(): Collection
    {
        $data = self::all();
        $items = [];
        foreach ($data['items'] as $item) {
            foreach ($item['brands'] as $slug => $name) {
                $items[$slug] = ($items[$slug] ?? 0) + 1;
            }
        }

        return collect($data['devices'])->groupBy('brand')->map(fn ($all, $slug) => [
            'slug' => $slug, 'name' => $all[0]['brand_name'], 'devices' => $all->count(), 'items' => $items[$slug] ?? 0,
        ])->sortBy(fn ($b) => mb_strtolower($b['name']))->keyBy('slug');
    }

    /** What the manufacturers in our data say about this type: usual interval and the middle half of the euro prices. */
    public static function facts(Collection $items): array
    {
        $months = $items->pluck('months')->filter()->sort()->values();
        $prices = $items->pluck('price_eur')->filter()->sort()->values();
        $at = fn (Collection $v, float $share) => $v[(int) round(($v->count() - 1) * $share)];

        return [
            'months' => $months->count() >= 5 ? (float) $months->countBy(fn ($m) => (string) $m)->sortDesc()->keys()->first() : null,
            'prices' => $prices->count() >= 5 ? [$at($prices, 0.25), $at($prices, 0.75)] : null,
        ];
    }

    /**
     * Items and devices for a search word: article number first, then names.
     *
     * @return array{items: Collection, devices: Collection}
     */
    public static function search(string $q): array
    {
        $q = mb_substr(trim($q), 0, 100);
        $number = self::norm($q);
        $words = array_values(array_filter(array_map(self::norm(...), preg_split('/[\s,;]+/u', $q) ?: []), fn ($w) => $w !== ''));
        if ($number === '') {
            return ['items' => collect(), 'devices' => collect()];
        }
        $every = fn (string $text) => collect($words)->every(fn ($w) => str_contains($text, $w));
        $data = self::all();
        $devices = collect($data['devices'])->filter(fn ($d) => $every(self::norm($d['full'])))
            ->sortBy(fn ($d) => [self::norm($d['name']) === $number || self::norm($d['full']) === $number ? 0 : 1, mb_strlen($d['full'])]);
        $items = collect($data['items'])->map(function ($i) use ($words, $every) {
            $score = 0;
            // "aquaphor ro-50s": the brand is no part of the article number
            $brand = self::norm(implode(' ', $i['brands']));
            $number = implode('', array_filter($words, fn ($w) => mb_strlen($w) < 3 || ! str_contains($brand, $w)));
            if ($number === '') {
                return ['score' => $every(self::norm($i['name']).$brand) ? 20 : 0] + $i;
            }
            foreach ($i['numbers'] as $n) {
                $n = self::norm($n);
                $score = max($score, $n === $number ? 100 : (mb_strlen($number) >= 3 && str_starts_with($n, $number) ? 60 : (mb_strlen($number) >= 4 && str_contains($n, $number) ? 40 : 0)));
            }
            if (! $score && $every(self::norm($i['name'].' '.implode(' ', $i['numbers']).' '.$i['type'].' '.$i['type_en'].' '.implode(' ', $i['brands'])))) {
                $score = 20;
            }

            return ['score' => $score] + $i;
        })->filter(fn ($i) => $i['score'] > 0)->sortBy([['score', 'desc'], ['kind', 'asc'], ['device_count', 'desc'], ['name', 'asc']]);

        return ['items' => $items->values(), 'devices' => $devices->values()];
    }

    /** Pages worth finding in a search engine: a real article number, a price or photo, and a device we have checked. */
    public static function indexable(array $item): bool
    {
        return $item['kind'] === ReplacementFilter::KIND_FILTER && $item['number'] !== null && $item['checked_device']
            && ($item['offers'][0]['price'] ?? null) !== null;
    }

    /** "6 Monate", "3–12 Monate", "2 Jahre" */
    public static function interval(array $item, bool $en = false): ?string
    {
        return (new ReplacementFilter(['lifetime_months' => $item['months'], 'lifetime_min_months' => $item['months_min']]))->interval($en ? 'en' : 'de');
    }

    public static function money(float $amount, string $currency, bool $en = false): string
    {
        $symbol = Product::currencySymbol($currency);
        $number = number_format($amount, 2, $en ? '.' : ',', $en ? ',' : '.');

        return $en && mb_strlen($symbol) === 1 ? $symbol.$number : $number.' '.$symbol;
    }

    private static function norm(?string $v): string
    {
        return preg_replace('/[^\p{L}\p{N}]+/u', '', mb_strtolower((string) $v));
    }

    private static function build(): array
    {
        // without the long texts and specs: the build runs inside a page request
        $products = Product::published()->with('brand:id,slug,name', 'category:id,name_de,name_en')->orderBy('id')
            ->get(['id', 'slug', 'name', 'brand_id', 'brand_name', 'category_id', 'image', 'needs_check'])->keyBy('id');
        $rows = ReplacementFilter::where('visible', true)->whereIn('product_id', $products->keys())->orderBy('sort')->orderBy('id')->get();
        $groups = $rows->groupBy(function (ReplacementFilter $r) use ($products) {
            $number = self::norm($r->model_number);
            // short numbers ("CF", "720") mean different things at different brands
            $scope = mb_strlen($number) >= 5 ? '' : self::brandOf($products[$r->product_id])[0];

            return $number !== '' ? $scope.'#'.$number : $scope.'|'.self::norm($r->name);
        });
        $items = $aliases = $devices = [];
        foreach ($groups->sortBy(fn ($g) => $g->min('id')) as $key => $group) {
            $item = self::item((string) $key, $group, $products);
            [$first, $others] = [$item['slug'], $item['alias']];
            if (isset($items[$first]) || isset($aliases[$first])) {
                $item['slug'] = $first.'-'.substr(md5((string) $key), 0, 6);
            }
            unset($item['alias']);
            $items[$item['slug']] = $item;
            foreach ($others as $alias) {
                $aliases[$alias] ??= $item['slug'];
            }
        }
        foreach ($items as $slug => $item) {
            unset($aliases[$slug]);
            foreach ($item['devices'] as $id) {
                $p = $products[$id];
                [$brand, $name] = self::brandOf($p);
                $devices[$p->slug] ??= ['slug' => $p->slug, 'name' => $p->name, 'full' => $p->fullName(), 'brand' => $brand, 'brand_name' => $name,
                    'image' => $p->photo(), 'category' => $p->category?->name_de, 'category_en' => $p->category?->name_en, 'filters' => [], 'parts' => []];
                $devices[$p->slug][$item['kind'] === ReplacementFilter::KIND_FILTER ? 'filters' : 'parts'][] = $slug;
            }
            $items[$slug]['devices'] = array_map(fn ($id) => $products[$id]->slug, $item['devices']);
        }
        ksort($devices);

        return ['items' => $items, 'devices' => $devices, 'aliases' => $aliases];
    }

    /** @return array{string, string} slug and name */
    private static function brandOf(Product $p): array
    {
        return [$p->brand?->slug ?? Str::slug((string) $p->brand_name) ?: 'marke', $p->brand?->name ?? (string) $p->brand_name];
    }

    private static function item(string $key, Collection $rows, Collection $products): array
    {
        $most = fn (Collection $values) => $values->filter()->countBy()->sortDesc()->keys()->first();
        // "Sedimentpatrone 5 µm, Stufe 1": the stage belongs to the device, not to the cartridge
        $names = $rows->map(fn ($r) => trim(preg_replace('/,\s*Stufe\s*\d+$|\s*\((?:Alternative|nach Wahl)\)$/u', '', $r->name)));
        $perName = $names->countBy();
        $name = $perName->keys()->sortBy(fn ($n) => [-$perName[$n], -mb_strlen((string) $n)])->first();
        $brands = [];
        $perBrand = $rows->unique('product_id')->countBy(function ($r) use ($products, &$brands) {
            [$slug, $label] = self::brandOf($products[$r->product_id]);
            $brands[$slug] = $label;

            return $slug;
        });
        $main = $perBrand->sortDesc()->keys()->first();
        $brands = [$main => $brands[$main]] + $brands;
        $number = $most($rows->pluck('model_number')->map(fn ($n) => trim((string) $n)));
        $number = $number === null ? null : (string) $number;
        $tail = fn (?string $n, string $label) => Str::limit($n !== null && Str::slug($n) !== '' ? Str::slug($n) : (Str::slug($label) ?: substr(md5($key), 0, 8)), 80, '');
        $alias = [];
        foreach (array_keys($brands) as $slug) {
            foreach ($rows as $r) {
                $alias[] = rtrim($slug.'-'.$tail(trim((string) $r->model_number) ?: null, $names[$rows->search($r)]), '-');
            }
        }
        $offers = $rows->filter(fn ($r) => $r->buyUrl() !== null)
            ->sortBy(fn ($r) => [$r->price === null ? 1 : 0, $r->currencyCode() === 'EUR' ? 0 : 1, (float) $r->price / max(1, (int) $r->pack_size)])
            ->unique(fn ($r) => rtrim((string) $r->source_url, '/'))
            ->map(fn ($r) => ['url' => $r->buyUrl(), 'host' => preg_replace('/^www\./', '', (string) parse_url((string) $r->source_url, PHP_URL_HOST)),
                'price' => $r->price, 'currency' => $r->currencyCode(), 'pack' => max(1, (int) $r->pack_size), 'checked' => $r->checked_at?->toDateString()])->values()->all();
        $type = $most($rows->pluck('filter_type'));
        $euro = $rows->filter(fn ($r) => $r->price !== null && $r->currencyCode() === 'EUR')->sortBy(fn ($r) => $r->price / max(1, (int) $r->pack_size))->first();
        $timed = $rows->filter(fn ($r) => $r->lifetime_months > 0);
        $months = $timed->max('lifetime_months');
        $min = $timed->map(fn ($r) => $r->lifetime_min_months > 0 ? $r->lifetime_min_months : $r->lifetime_months)->min();
        $devices = $rows->pluck('product_id')->unique()->sortBy(fn ($id) => mb_strtolower($products[$id]->fullName()))->values();

        return [
            'slug' => rtrim($main.'-'.$tail($number, (string) $name), '-'),
            'alias' => array_values(array_unique($alias)),
            'name' => (string) $name,
            'number' => $number,
            'numbers' => $rows->pluck('model_number')->map(fn ($n) => trim((string) $n))->filter()->unique()->values()->all(),
            'kind' => $rows->contains('kind', ReplacementFilter::KIND_FILTER) ? ReplacementFilter::KIND_FILTER : ReplacementFilter::KIND_PART,
            'type' => $type,
            'type_en' => ReplacementFilter::TYPES[$type] ?? null,
            'brands' => $brands,
            'image' => $rows->first(fn ($r) => $r->imageUrl() !== null)?->image,
            'months' => $months,
            'months_min' => $min !== null && $min < $months ? $min : null,
            'price_eur' => $euro?->price,
            'per_year' => $euro && $months ? $euro->price / max(1, (int) $euro->pack_size) * 12 / $months : null,
            'offers' => $offers,
            'devices' => $devices->all(),
            'device_count' => $devices->count(),
            'checked_device' => $devices->contains(fn ($id) => ! $products[$id]->needs_check),
            'checked' => $rows->max('checked_at')?->toDateString(),
            'rows' => $rows->pluck('id')->all(),
        ];
    }
}
