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
        'electrodeionization' => ['umkehrosmoseanlagen'],
        'pfas-drinking-water' => ['umkehrosmoseanlagen', 'trinkwasserfilter'],
        'microplastics-water' => ['umkehrosmoseanlagen', 'trinkwasserfilter'],
        'activated-carbon' => ['trinkwasserfilter', 'kannenfilter', 'duschfilter'],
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

    /** Links from a guide to the devices that use the method, for the end of the article. */
    public static function articleBlock(string $slug): string
    {
        $counts = self::counts();
        $keys = array_values(array_filter(self::ARTICLES[$slug] ?? [], fn ($k) => isset($counts[$k])));

        return $keys ? view('categories.article-block', ['keys' => $keys, 'counts' => $counts,
            'products' => self::products($keys[0])->take(4)])->render() : '';
    }
}
