<?php

namespace App\Http\Controllers;

use App\Models\Product;
use App\Support\CategoryPages;

/** Landing pages of the product categories: /kategorien and /kategorien/{key}. */
class CategoryController extends Controller
{
    public function index()
    {
        return view('categories.index', ['counts' => CategoryPages::counts()]);
    }

    public function show(string $key)
    {
        if (! CategoryPages::find($key)) {
            return PageController::notFound();
        }
        $products = CategoryPages::products($key);
        if ($products->isEmpty()) {
            return redirect('/products', 302);
        }
        $euro = $products->filter(fn (Product $p) => $p->price && strtoupper($p->currency ?: 'EUR') === 'EUR');
        $top = \Illuminate\Database\Eloquent\Collection::make($products->take(8))->load('replacementFilters');

        return view('categories.show', [
            'key' => $key,
            'text' => CategoryPages::text($key),
            'products' => $products,
            'top' => $top,
            'priced' => $euro->count(),
            'min' => $euro->min('price'),
            'max' => $euro->max('price'),
            'brands' => $products->pluck('brand')->filter()->unique('id')->sortBy(fn ($b) => mb_strtolower($b->name))->values(),
            'pairs' => VersusController::indexablePairs()->filter(function ($pair) use ($products) {
                static $slugs = null;
                $slugs ??= $products->pluck('slug')->flip();
                [$a, $b] = explode('-vs-', $pair);

                return isset($slugs[$a], $slugs[$b]);
            })->take(6)->values(),
            'counts' => CategoryPages::counts(),
        ]);
    }
}
