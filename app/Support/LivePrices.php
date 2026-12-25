<?php

namespace App\Support;

use App\Models\Product;

/**
 * Migrated pages carry the price as text (product page, JSON-LD, product cards on /products, brand pages, home).
 * The database is the truth: the agent or the admin changes products.price, and the stored text follows at render.
 */
class LivePrices
{
    private const CARD = '#(<div class="product-card" data-product-id="([^"]+)">)(.*?)(</button></div></div>)#s';

    public static function label(Product $p): ?string
    {
        if ($p->price === null) {
            return null;
        }

        return $p->money($p->price).(($p->extra['price_excl_vat'] ?? false) ? ' zzgl. MwSt.' : '');
    }

    /** Stored cards have German labels only: give them data-de/data-en like resources/views/products/card.blade.php. */
    public static function cardLabels(string $html): string
    {
        return preg_replace_callback(self::CARD, function ($m) {
            $body = strtr($m[3], [
                '<div class="rating">Herstellerdaten</div>' => '<div class="rating" data-de="Herstellerdaten" data-en="Manufacturer data">Herstellerdaten</div>',
                '<span>Technologie: ' => '<span><span data-de="Technologie" data-en="Technology">Technologie</span>: ',
                '<span>Tanklos: Ja</span>' => '<span><span data-de="Tanklos" data-en="Tankless">Tanklos</span>: <span data-de="Ja" data-en="Yes">Ja</span></span>',
                '<span>Tanklos: Nein</span>' => '<span><span data-de="Tanklos" data-en="Tankless">Tanklos</span>: <span data-de="Nein" data-en="No">Nein</span></span>',
                '<span>Bauart: ' => '<span><span data-de="Bauart" data-en="Type">Bauart</span>: ',
                '<span>Tanklos: ' => '<span><span data-de="Tanklos" data-en="Tankless">Tanklos</span>: ',
            ]);
            $body = preg_replace('#(<a class="btn small" href="[^"]*")>Alle Daten</a>#', '$1 data-de="Alle Daten" data-en="All data">Alle Daten</a>', $body);

            return $m[1].$body.$m[4];
        }, $html);
    }

    /** Price blocks of the product cards on a listing page. */
    public static function cards(string $html): string
    {
        $html = self::cardLabels($html);
        if (! preg_match_all(self::CARD, $html, $all)) {
            return $html;
        }
        $products = Product::published()->whereIn('slug', array_unique($all[2]))->get()->keyBy('slug');
        // products maintained by their brand: name, photo and values of the stored card are outdated
        $own = Product::published()->whereNotNull('brand_fields')->with(['brand', 'category', 'replacementFilters'])->get()
            ->filter->hasBrandContent()->map->compareCard()->keyBy('id');

        return preg_replace_callback(self::CARD, function ($m) use ($products, $own) {
            if ($card = $own[$m[2]] ?? null) {
                return view('products.card', ['card' => $card])->render();
            }
            $label = ($p = $products[$m[2]] ?? null) ? self::label($p) : null;
            if ($p && VerifiedBrands::has($p->brand_id) && ! str_contains($m[3], 'verified-badge" data-de="✓')) {
                $m[3] = preg_replace('#<div class="brand">[^<]*</div>#', '$0'.VerifiedBrands::badge(), $m[3], 1);
                $m[0] = $m[1].$m[3].$m[4];
            }
            if ($label === null) {
                return $m[0];
            }

            return $m[1].preg_replace('#(<div class="price">)[^<]*(</div>)#', '${1}'.str_replace(['\\', '$'], ['\\\\', '\\$'], e($label)).'${2}', $m[3], 1).$m[4];
        }, $html);
    }

    /** The product's own page: the price block and the Offer in JSON-LD. */
    public static function productPage(Product $p, string $main, ?string $head): array
    {
        $label = self::label($p);
        if ($label === null) {
            return [$main, $head];
        }
        $main = preg_replace('#(<div class="price">)[^<]*(</div>)#', '${1}'.str_replace(['\\', '$'], ['\\\\', '\\$'], e($label)).'${2}', $main, 1);
        // "Preisstatus" row of legacy pages
        $main = preg_replace('#(<td>Preisstatus</td><td>)[^<]*(</td>)#u', '${1}'.str_replace(['\\', '$'], ['\\\\', '\\$'], e($label)).'${2}', $main, 1);
        if ($head !== null) {
            $amount = number_format((float) $p->price, 2, '.', '');
            $head = preg_replace('/("price"\s*:\s*)("?)[0-9.]+\2/', '${1}"'.$amount.'"', $head);
            $head = preg_replace('/("priceCurrency"\s*:\s*)"[A-Z]{3}"/', '${1}"'.strtoupper($p->currency ?: 'EUR').'"', $head);
        }

        return [$main, $head];
    }
}
