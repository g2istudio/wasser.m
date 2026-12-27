<?php

namespace App\Http\Controllers;

use App\Models\Brand;
use App\Models\Category;
use App\Models\Page;
use App\Models\Product;
use App\Models\Review;

/** JSON feeds in the legacy data/*.json format, consumed by assets/app.js. */
class DataController extends Controller
{
    private const FLAGS = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION;

    public function products()
    {
        $data = Product::published()->with('brand')->orderBy('id')->get()->map->toLegacyArray();

        return response()->json($data, 200, [], self::FLAGS);
    }

    public function brands()
    {
        $data = Brand::public()->withCount(['products' => fn ($q) => $q->published()])->orderBy('id')->get()->map->toLegacyArray();

        return response()->json($data, 200, [], self::FLAGS);
    }

    public function categories()
    {
        $data = Category::orderBy('id')->get()->map(fn ($c) => [
            'id' => $c->slug, 'name_de' => $c->name_de, 'name_en' => $c->name_en, 'icon' => $c->icon,
        ]);

        return response()->json($data, 200, [], self::FLAGS);
    }

    public function reviews()
    {
        $data = Review::own()->approved()->with('product:id,slug,legacy_id')->orderBy('id')->get()->map(fn ($r) => [
            'id' => $r->legacy_id ?: (string) $r->id,
            'product_id' => $r->product->legacy_id ?: $r->product->slug,
            'author' => $r->author,
            'country' => $r->country,
            'rating' => $r->rating,
            'title' => $r->title,
            'helpful' => $r->helpful,
            'verified' => $r->verified,
        ]);

        return response()->json($data, 200, [], self::FLAGS);
    }

    /** window.WM_PRODUCTS for assets/app.js (search, filters, comparison). */
    public function catalogJs()
    {
        $js = \Illuminate\Support\Facades\Cache::rememberForever('catalog.js.v2', function () {
            $cards = Product::published()->with(['brand', 'category', 'replacementFilters'])->orderBy('id')->get()
                ->sortBy(fn (Product $p) => $p->extra['compare_order'] ?? PHP_INT_MAX)
                ->map(fn (Product $p) => $p->compareCard() + ['filters' => \App\Support\CatalogFilters::keys($p), 'stage_counts' => \App\Support\CatalogFilters::stages($p)])->values();

            return 'window.WM_PRODUCTS='.json_encode($cards, self::FLAGS | JSON_HEX_TAG).';';
        });

        if (config('wasser.links.enabled')) {
            $js .= 'window.WM_LINKS=true;';  // the form for links of other shops on /compare
        }

        return response($js, 200, [
            'Content-Type' => 'application/javascript; charset=UTF-8',
            'Cache-Control' => 'public, max-age=300',
        ]);
    }

    /** Brand => devices with known replacement filters, for the two lists on /ersatzfilter. */
    public function filterDevices()
    {
        $data = collect(\App\Support\FilterCatalog::all()['devices'])->sortBy(fn ($d) => mb_strtolower($d['name']), SORT_NATURAL)
            ->groupBy('brand')->map(fn ($all) => $all->map(fn ($d) => [$d['slug'], $d['name']])->values());

        return response()->json($data, 200, ['Cache-Control' => 'public, max-age=300'], self::FLAGS);
    }

    public function sitemap()
    {
        $site = config('wasser.site_url');
        $pages = Page::where('in_sitemap', true)->with('pageable')->orderBy('path')->get();
        // stored pages of hidden products and of brands without a published product redirect: not for the sitemap
        $emptyBrands = \App\Models\Brand::whereDoesntHave('products', fn ($q) => $q->published())->pluck('slug')->flip();
        $pages = $pages->reject(fn ($p) => ($p->pageable instanceof Product && $p->pageable->status !== Product::STATUS_PUBLISHED)
            || (preg_match('#^brands/(.+?)(-en)?$#', $p->path, $m) && isset($emptyBrands[$m[1]])))->values();
        // sample reviews and the old bottle list redirect
        $pages = $pages->reject(fn ($p) => str_starts_with($p->path, 'community/') || $p->path === 'hydrogen-bottles')->values();
        $paths = $pages->pluck('path')->flip();
        $extra = Product::confirmed()->with('brand')->get()->reject(fn ($p) => isset($paths['products/'.$p->slug]));
        $brands = \App\Models\Brand::public()->whereHas('products', fn ($q) => $q->published())->get()
            ->reject(fn ($b) => isset($paths['brands/'.$b->slug]));

        return response()->view('sitemap', compact('site', 'pages', 'extra', 'brands'))
            ->header('Content-Type', 'application/xml; charset=UTF-8');
    }
}
