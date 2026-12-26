<?php

namespace App\Support;

use App\Models\Product;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

/**
 * Landing pages for what people search for: /kategorien/{key}.
 * Products come from the unified categories, or from a pattern where the taxonomy has no category of its own
 * (shower filters, jugs, UV). Texts live in resources/data/category-pages.php.
 */
class CategoryPages
{
    /** Cards shown with photo; the rest of a large category is listed as links. */
    public const CARDS = 48;

    /** guide article => landing pages it leads to */
    public const ARTICLES = [
        'reverse-osmosis' => ['umkehrosmoseanlagen', 'untertisch-umkehrosmose', 'auftisch-umkehrosmose'],
        'tds' => ['umkehrosmoseanlagen', 'auftisch-umkehrosmose'],
        'nanofiltration' => ['umkehrosmoseanlagen', 'wasserenthaerter'],
        'electrodeionization' => ['umkehrosmoseanlagen', 'gewerbe-industrie'],
        'pfas-drinking-water' => ['umkehrosmoseanlagen', 'trinkwasserfilter'],
        'microplastics-water' => ['umkehrosmoseanlagen', 'trinkwasserfilter'],
        'activated-carbon' => ['trinkwasserfilter', 'kannenfilter', 'kuechen-wassersysteme', 'duschfilter'],
        'ceramic-filtration' => ['trinkwasserfilter'],
        'ultrafiltration' => ['trinkwasserfilter', 'hauswasserfilter'],
        'kdf-media' => ['duschfilter', 'hauswasserfilter'],
        'ion-exchange' => ['wasserenthaerter', 'kannenfilter'],
        'ph-drinking-water' => ['wasserionisierer', 'umkehrosmoseanlagen'],
        'electrolysis-water' => ['wasserionisierer', 'wasserstoffflaschen'],
        'hydrogen-generation' => ['wasserstoffflaschen', 'wasserionisierer'],
        'legionella-biofilm' => ['uv-systeme', 'duschfilter'],
        'uv-c-water' => ['uv-systeme', 'hauswasserfilter'],
        'ozone-water' => ['uv-systeme', 'hauswasserfilter'],
    ];

    /** Sections of /kategorien: key => [de, en, page keys]. "ro" is shown inside "kitchen" as one family. */
    public const GROUPS = [
        'ro' => ['Umkehrosmose', 'Reverse osmosis', ['umkehrosmoseanlagen', 'untertisch-umkehrosmose', 'tanklose-umkehrosmose', 'auftisch-umkehrosmose']],
        'kitchen' => ['Weitere Filter für die Küche', 'Other filters for the kitchen', ['trinkwasserfilter', 'kannenfilter', 'kuechen-wassersysteme', 'wasserspender']],
        'house' => ['Ganzes Haus', 'Whole house', ['hauswasserfilter', 'wasserenthaerter', 'uv-systeme']],
        'shower' => ['Dusche', 'Shower', ['duschfilter']],
        'special' => ['Spezielle Geräte', 'Special devices', ['wasserstoffflaschen', 'wasserionisierer', 'gewerbe-industrie', 'membranen-komponenten']],
    ];

    /** Buttons of /kategorien, they open the catalogue with this filter: key of CatalogFilters => [de, en, short de, short en] */
    public const TASKS = [
        'limescale' => ['Kalk', 'Limescale', 'Hartes Wasser, Ablagerungen', 'Hard water, deposits'],
        'bacteria' => ['Bakterien', 'Bacteria', 'Keime im Wasser', 'Germs in the water'],
        'chlorine' => ['Chlor', 'Chlorine', 'Geruch und Geschmack', 'Smell and taste'],
        'pollutants' => ['Schadstoffe', 'Pollutants', 'Schwermetalle, PFAS, Pestizide', 'Heavy metals, PFAS, pesticides'],
    ];

    /** With fewer euro prices a usual price would say more about single devices than about the category. */
    private const MIN_PRICES = 8;

    private const SITE = ' | WASSER.MARKET';

    private const TITLE_LENGTH = 62;

    private const DESCRIPTION_LENGTH = 160;

    private static ?array $pages = null;

    /** @return array<string, array> key => page definition */
    public static function all(): array
    {
        return self::$pages ??= require resource_path('data/category-pages.php');
    }

    public static function find(string $key): ?array
    {
        return self::all()[$key] ?? null;
    }

    public static function url(string $key): string
    {
        return '/kategorien/'.$key;
    }

    /** Texts in the language of the page. */
    public static function text(string $key): array
    {
        return self::all()[$key][app()->getLocale() === 'en' ? 'en' : 'de'];
    }

    /**
     * Title and description for search engines. The texts carry :n (devices) and :brands; the usual price and the
     * site name are added where the result still fits into a search result.
     *
     * @return array{title:string,description:string}
     */
    public static function meta(string $key): array
    {
        $facts = Cache::remember('category-page.facts.'.$key.'.'.CatalogVersion::get(), 86400, function () use ($key) {
            $products = self::products($key);

            return [':n' => $products->count(), ':brands' => $products->pluck('brand_name')->map(fn ($b) => mb_strtolower(trim((string) $b)))->filter()->unique()->count()];
        });
        $title = strtr(self::text($key)['title'], $facts);
        $description = strtr(self::text($key)['description'], $facts);
        if ($price = self::usualPrices()[$key] ?? null) {
            $en = app()->getLocale() === 'en';
            $money = fn (int $v) => number_format($v, 0, $en ? '.' : ',', $en ? ',' : '.');
            $tail = $en ? ' Usually €'.$money($price[0]).'–'.$money($price[1]).'.' : ' Üblich: '.$money($price[0]).'–'.$money($price[1]).' €.';
            $description .= mb_strlen($description.$tail) <= self::DESCRIPTION_LENGTH ? $tail : '';
        }

        return ['title' => $title.(mb_strlen($title.self::SITE) <= self::TITLE_LENGTH ? self::SITE : ''), 'description' => $description];
    }

    /** The most specific page a device belongs to: jug, shower and UV before the category of the taxonomy. */
    public static function forProduct(Product $p): ?string
    {
        $slug = $p->category?->slug;
        $plain = null;
        foreach (self::all() as $key => $page) {
            if (($page['categories'] ?? null) !== null && ! in_array($slug, $page['categories'], true)) {
                continue;
            }
            if (isset($page['pattern'])) {
                if (preg_match($page['pattern'], $p->name.' '.$p->slug.' '.$p->category_label)) {
                    return $key;
                }
            } elseif (count($page['categories']) === 1) {
                $plain ??= $key;
            }
        }

        return $plain;
    }

    /** Picture for shared links: the first device of the page with a photo of its own. */
    public static function image(Collection $products): string
    {
        $site = config('wasser.site_url');
        $url = $products->first(fn (Product $p) => $p->photo() !== Product::PHOTO_PLACEHOLDER)?->imageUrl() ?? '/assets/img/wasser-market-logo.jpg';
        if (str_starts_with($url, url('/').'/')) {
            $url = parse_url($url, PHP_URL_PATH);
        }

        return str_starts_with($url, 'http') ? $url : $site.'/'.ltrim($url, '/');
    }

    public static function query(string $key)
    {
        $page = self::all()[$key];

        return Product::confirmed()->when($page['categories'] ?? null, fn ($q, $slugs) => $q->whereHas('category', fn ($c) => $c->whereIn('slug', $slugs)));
    }

    /** @return Collection<int, Product> best documented devices first, brands mixed */
    public static function products(string $key): Collection
    {
        $page = self::all()[$key];
        $ids = Cache::remember('category-page.'.$key.'.'.CatalogVersion::get(), 86400, function () use ($key, $page) {
            $list = self::query($key)->with('category')->get();
            if ($pattern = $page['pattern'] ?? null) {
                $list = $list->filter(fn (Product $p) => preg_match($pattern, $p->name.' '.$p->slug.' '.$p->category_label));
            }
            $scored = $list->map(fn (Product $p) => ['id' => $p->id, 'brand' => $p->brand_name, 'name' => $p->name, 'score' => self::completeness($p)])
                ->sortBy([['score', 'desc'], ['name', 'asc']])->values();
            $seen = [];

            // the best device of every brand first, then the second best ones, ...
            return $scored->map(function (array $r) use (&$seen) {
                $r['round'] = $seen[$r['brand']] = ($seen[$r['brand']] ?? -1) + 1;

                return $r;
            })->sortBy([['round', 'asc'], ['score', 'desc'], ['name', 'asc']])->pluck('id')->all();
        });
        $found = Product::with(['brand', 'category'])->whereIn('id', $ids)->get()->keyBy('id');

        return collect($ids)->map(fn ($id) => $found[$id] ?? null)->filter()->values();
    }

    /** How much a visitor learns from the card: price, photo and number of specs. Industrial plants come after devices for homes. */
    private static function completeness(Product $p): float
    {
        return ($p->price ? ($p->price > 8000 ? 0 : 2) : 0) + ($p->photo() !== Product::PHOTO_PLACEHOLDER ? 1 : 0) + min(count($p->specs ?? []), 15) / 15;
    }

    /** @return array<string, int> landing pages with at least one device => number of devices */
    public static function counts(): array
    {
        return Cache::remember('category-page.counts.'.CatalogVersion::get(), 86400, fn () => collect(self::all())
            ->map(fn ($page, $key) => self::products($key)->count())->filter()->all());
    }

    /** @return array<string, array{int, int}> page key => usual price: the middle half of the euro prices, rounded */
    public static function usualPrices(): array
    {
        return Cache::remember('category-page.prices.'.CatalogVersion::get(), 86400, fn () => collect(self::all())->map(function ($page, $key) {
            $prices = self::products($key)->filter(fn (Product $p) => $p->price > 0 && strtoupper($p->currency ?: 'EUR') === 'EUR')
                ->map(fn (Product $p) => (float) $p->price)->sort()->values();
            if ($prices->count() < self::MIN_PRICES) {
                return null;
            }
            $at = function (float $share) use ($prices) {
                $price = $prices[(int) round(($prices->count() - 1) * $share)];
                $step = $price < 100 ? 5 : ($price < 1000 ? 10 : 50);

                return (int) max($step, round($price / $step) * $step);
            };

            return [$at(0.25), $at(0.75)];
        })->filter()->all());
    }

    /** @return array<string, int> key of TASKS => devices the catalogue shows with this filter */
    public static function taskCounts(): array
    {
        return Cache::remember('category-page.tasks.'.CatalogVersion::get(), 86400, function () {
            $hits = Product::published()->with(['category', 'replacementFilters'])->get()->flatMap(fn (Product $p) => CatalogFilters::keys($p))->countBy();

            return collect(self::TASKS)->map(fn ($task, $key) => $hits[$key] ?? 0)->filter()->all();
        });
    }

    /** Links from a guide to the devices that use the method, for the end of the article. */
    public static function articleBlock(string $slug): string
    {
        $counts = self::counts();
        $keys = array_values(array_filter(self::ARTICLES[$slug] ?? [], fn ($k) => isset($counts[$k])));

        return $keys ? view('categories.article-block', ['keys' => $keys, 'counts' => $counts,
            'products' => self::products($keys[0])->take(4)])->render() : '';
    }
}
