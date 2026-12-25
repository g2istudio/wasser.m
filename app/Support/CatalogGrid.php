<?php

namespace App\Support;

use App\Models\Product;
use Illuminate\Support\Facades\Cache;

/**
 * Keeps the product grid of the imported /products page in sync with the
 * database: cards of unpublished products are removed, cards for products
 * added after the migration are appended after the last curated card. Adds the
 * checkbox filters (CatalogFilters).
 */
class CatalogGrid
{
    private const CARD = '#<div class="product-card" data-product-id="([^"]+)">.*?</button></div></div>#s';

    /** Rendering 1,200 cards takes seconds: the result is kept until a product or the code changes. */
    public static function cached(string $html): string
    {
        $state = implode('.', [CatalogVersion::get(), config('wasser.asset_version'), md5($html)]);
        $kept = Cache::get($key = 'catalog.grid.'.app()->getLocale());
        if (is_array($kept) && $kept['state'] === $state) {
            return $kept['html'];
        }
        $out = self::sync($html);
        Cache::put($key, ['state' => $state, 'html' => $out], 3600);

        return $out;
    }

    public static function sync(string $html): string
    {
        $html = self::categoryOptions($html);
        // checkboxes above the grid, right after the heading with the number of models
        $html = preg_replace('#(?=<div class="product-grid" id="productCatalogGrid">)#', view('products.filters')->render(), $html, 1);
        $published = Product::published()->with(['brand', 'category'])->get();
        $liveIds = $published->map(fn (Product $p) => $p->compareCard()['id'])->flip();

        $present = [];
        $html = preg_replace_callback(self::CARD, function ($m) use ($liveIds, &$present) {
            $present[$m[1]] = true;

            return isset($liveIds[$m[1]]) ? $m[0] : '';
        }, $html);

        $missing = $published
            ->sortBy(fn (Product $p) => $p->extra['compare_order'] ?? PHP_INT_MAX)
            ->map(fn (Product $p) => $p->compareCard())
            ->reject(fn (array $card) => isset($present[$card['id']]))
            ->map(fn (array $card) => view('products.card', ['card' => $card])->render())
            ->implode('');

        if ($missing === '' || ! preg_match_all(self::CARD, $html, $all, PREG_OFFSET_CAPTURE)) {
            return $html;
        }
        $last = end($all[0]);
        $pos = $last[1] + strlen($last[0]);

        return substr($html, 0, $pos).$missing.substr($html, $pos);
    }

    /** Category filter options from the unified taxonomy (only categories that have products). */
    private static function categoryOptions(string $html): string
    {
        $options = '<option data-de="Alle Kategorien" data-en="All categories" value="">Alle Kategorien</option>';
        $cats = \App\Models\Category::withCount(['products' => fn ($q) => $q->published()])->orderBy('sort')->get()
            ->where('products_count', '>', 0);
        foreach ($cats as $c) {
            $options .= "\n".'<option data-de="'.e($c->name_de).'" data-en="'.e($c->name_en).'" value="'.e($c->name_en).'">'.e($c->name_de).' ('.$c->products_count.')</option>';
        }

        return preg_replace('#(<select id="filterCategory">).*?(</select>)#s', '$1'.str_replace(['\\', '$'], ['\\\\', '\\$'], $options).'$2', $html, 1);
    }
}
