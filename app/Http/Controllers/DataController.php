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
        $data = Brand::withCount(['products' => fn ($q) => $q->published()])->orderBy('id')->get()->map->toLegacyArray();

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
        $data = Review::approved()->with('product:id,slug,legacy_id')->orderBy('id')->get()->map(fn ($r) => [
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

    public function sitemap()
    {
        $site = config('wasser.site_url');
        $pages = Page::where('in_sitemap', true)->with('pageable')->orderBy('path')->get();
        $paths = $pages->pluck('path')->flip();
        $extra = Product::published()->with('brand')->get()->reject(fn ($p) => isset($paths['products/'.$p->slug]));

        return response()->view('sitemap', compact('site', 'pages', 'extra'))
            ->header('Content-Type', 'application/xml; charset=UTF-8');
    }
}
