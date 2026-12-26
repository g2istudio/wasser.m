<?php

namespace App\Http\Controllers;

use App\Models\Product;
use App\Support\CategoryPages;

/** Landing pages of the product categories: /kategorien and /kategorien/{key}. */
class CategoryController extends Controller
{
    public function index()
    {
        return view('categories.index', ['counts' => CategoryPages::counts(), 'prices' => CategoryPages::usualPrices(), 'tasks' => CategoryPages::taskCounts()]);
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
        // the middle 80 %: single industrial plants and spare parts would make the range meaningless
        $sorted = $euro->pluck('price')->sort()->values();
        $at = fn (float $share) => $sorted->isEmpty() ? null : $sorted[(int) round(($sorted->count() - 1) * $share)];
        $top = \Illuminate\Database\Eloquent\Collection::make($products->take(8))->load('replacementFilters');

        return view('categories.show', [
            'key' => $key,
            'text' => CategoryPages::text($key),
            'meta' => CategoryPages::meta($key),
            'image' => CategoryPages::image($products),
            'products' => $products,
            'top' => $top,
            'priced' => $euro->count(),
            'min' => $at(0.1),
            'max' => $at(0.9),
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
