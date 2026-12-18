<?php

namespace App\Support;

use App\Models\Product;

/**
 * Keeps the product grid of the imported /products page in sync with the
 * database: cards of unpublished products are removed, cards for products
 * added after the migration are appended after the last curated card.
 */
class CatalogGrid
{
    private const CARD = '#<div class="product-card" data-product-id="([^"]+)">.*?</button></div></div>#s';

    public static function sync(string $html): string
    {
        $published = Product::published()->with('brand')->get();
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
}
