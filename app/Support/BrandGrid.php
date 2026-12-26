<?php

namespace App\Support;

use App\Models\Brand;

/** The stored brand directory (/brands) plus the public brands added later by the discovery batches. */
class BrandGrid
{
    public const COUNTRIES = [
        'DE' => ['germany', 'Deutschland'], 'AT' => ['austria', 'Österreich'], 'CH' => ['switzerland', 'Schweiz'],
        'FR' => ['france', 'Frankreich'], 'IT' => ['italy', 'Italien'], 'ES' => ['spain', 'Spanien'],
        'NL' => ['netherlands', 'Niederlande'], 'BE' => ['belgium', 'Belgien'], 'PL' => ['poland', 'Polen'],
        'GB' => ['united kingdom', 'Vereinigtes Königreich'], 'UK' => ['united kingdom', 'Vereinigtes Königreich'],
        'PT' => ['portugal', 'Portugal'], 'DK' => ['denmark', 'Dänemark'], 'SE' => ['sweden', 'Schweden'],
        'CZ' => ['czech republic', 'Tschechien'], 'LU' => ['luxembourg', 'Luxemburg'], 'IE' => ['ireland', 'Irland'],
    ];

    /** German country name for a stored code ("DE" -> "Deutschland"); other values unchanged. */
    /** Stored cards say "Germany · 3 Modelle" with a stale count and no English: recount from the catalogue, add data-en. */
    public static function translateMeta(string $html): string
    {
        $counts = Brand::withCount(['products' => fn ($q) => $q->published()])->pluck('products_count', 'slug');

        return preg_replace_callback('/(<a class="brand-directory-card" href="\/brands\/([^"]+)"[^>]*>)(.*?)(<\/a>)/su', function ($card) use ($counts) {
            $body = preg_replace_callback('/<(p|span) class="brand-meta">([^<]*)<\/\1>/u', function ($m) use ($counts, $card) {
                $de = $m[2];
                if (isset($counts[$card[2]]) && $counts[$card[2]] > 0) {
                    $n = (int) $counts[$card[2]];
                    $de = preg_replace('/\d+\s+Modelle?\b/u', $n.' '.($n === 1 ? 'Modell' : 'Modelle'), $de);
                }
                $de = preg_replace('/\b1\s+Modelle\b/u', '1 Modell', $de);
                $en = preg_replace(['/(\d+)\s+Modelle\b/u', '/(\d+)\s+Modell\b/u', '/\b1 models\b/u'], ['$1 models', '$1 model', '1 model'], $de);

                return '<'.$m[1].' class="brand-meta" data-de="'.$de.'" data-en="'.$en.'">'.$de.'</'.$m[1].'>';
            }, $card[3]);

            return $card[1].$body.$card[4];
        }, $html);
    }

    public static function countryName(?string $country): ?string
    {
        return $country ? (self::COUNTRIES[strtoupper($country)][1] ?? $country) : null;
    }

    /**
     * A stored brand page ("/brands/sydros", migrated HTML) lists the models known at migration time:
     * published products of that brand without a link on the page are added as cards before </main>.
     */
    public static function syncBrandPage(string $html, Brand $brand): string
    {
        $html = BrandLogo::brandPage($html, $brand);
        // cards of products hidden since the migration, and the model count of the profile box
        $hidden = $brand->products()->where('status', '!=', \App\Models\Product::STATUS_PUBLISHED)->get(['slug', 'legacy_id'])
            ->flatMap(fn ($p) => [$p->slug, $p->legacy_id])->filter()->flip();
        $html = preg_replace_callback('#<div class="product-card" data-product-id="([^"]+)">.*?</button></div></div>#s',
            fn ($m) => isset($hidden[$m[1]]) ? '' : $m[0], $html);
        $html = preg_replace('#(<dt[^>]*>Modelle</dt><dd>)\d+(</dd>)#', '${1}'.$brand->products()->published()->count().'${2}', $html);
        // the claim link stands in the breadcrumbs, the mark of a verified brand under the name and the introduction
        $html = preg_replace_callback('#<div class="breadcrumbs">#', fn ($m) => $m[0].trim(view('brands.claim', ['brand' => $brand])->render()), $html, 1);
        if (VerifiedBrands::has($brand->id)) {
            $html = preg_replace_callback('#</h1>(?:\s*<p\b[^>]*>.*?</p>)?#s', fn ($m) => $m[0].'<p>'.VerifiedBrands::badge().'</p>', $html, 1);
        }
        $missing = $brand->products()->published()->with('category')->orderBy('name')->get()
            ->reject(fn ($p) => preg_match('#href="(?:https://wasser\.market)?(?:\.\./)*/?(?:en/)?products/'.preg_quote($p->slug, '#').'"#', $html));
        if ($missing->isEmpty()) {
            return $html;
        }
        $cards = $missing->map(fn ($p) => view('products.card', ['card' => $p->compareCard()])->render())->implode('');
        $block = '<section class="container brand-more-products"><h2 data-de="Weitere Modelle von '.e($brand->name).'" data-en="More models from '.e($brand->name).'">Weitere Modelle von '.e($brand->name).'</h2><div class="product-grid">'.$cards.'</div></section>';
        $pos = strripos($html, '</main>');

        return $pos === false ? $html.$block : substr($html, 0, $pos).$block.substr($html, $pos);
    }

    public static function sync(string $html): string
    {
        $html = BrandLogo::cards(self::translateMeta($html));
        // stored cards of brands without a published product (BLANCO after its only card was hidden)
        // and of brands that maintain their profile themselves (added again below from the database)
        $empty = Brand::whereDoesntHave('products', fn ($q) => $q->published())->orWhereNotNull('portal_edited_at')->pluck('slug')->flip();
        $html = preg_replace_callback('#<a class="brand-directory-card" href="/brands/([^"]+)".*?</a>#s',
            fn ($m) => isset($empty[$m[1]]) ? '' : $m[0], $html);
        $brands = Brand::public()->withCount(['products' => fn ($q) => $q->published()])->orderBy('name')->get()
            ->filter(fn (Brand $b) => $b->products_count > 0)
            ->reject(fn (Brand $b) => str_contains($html, 'href="/brands/'.$b->slug.'"'));
        $cards = $brands->map(function (Brand $b) {
            $code = strtoupper((string) $b->country);
            [$en, $de] = self::COUNTRIES[$code] ?? [mb_strtolower((string) $b->country), (string) $b->country];
            $one = $b->products_count === 1;
            $metaDe = trim($de.' · '.$b->products_count.' '.($one ? 'Modell' : 'Modelle'), ' ·');
            $metaEn = trim(ucwords($en).' · '.$b->products_count.' '.($one ? 'model' : 'models'), ' ·');

            return '<a class="brand-directory-card" href="/brands/'.e($b->slug).'" data-brand-name="'.e(mb_strtolower($b->name)).'" data-brand-country="'.e($en).'">'
                .'<div class="brand-logo-wrap">'.BrandLogo::html($b).'</div>'
                .'<div class="brand-card-body"><span class="badge" data-de="Wasseraufbereitung" data-en="Water treatment">Wasseraufbereitung</span>'
                .'<h3>'.e($b->name).'</h3><p class="brand-meta" data-de="'.e($metaDe).'" data-en="'.e($metaEn).'">'.e($metaDe).'</p>'
                .'<span class="brand-link" data-de="Marke ansehen →" data-en="View brand →">Marke ansehen →</span></div></a>';
        })->implode('');

        $marker = strpos($html, '<div class="panel brand-empty"');
        if ($marker !== false && ($close = strrpos(substr($html, 0, $marker), '</div>')) !== false) {
            $html = substr($html, 0, $close).$cards.substr($html, $close);
        } else {
            $pos = strripos($html, '</main>');
            $block = '<div class="container brand-directory">'.$cards.'</div>';
            $html = $pos === false ? $html.$block : substr($html, 0, $pos).$block.substr($html, $pos);
        }
        $total = substr_count($html, 'class="brand-directory-card"');
        $verified = Brand::whereKey(array_keys(VerifiedBrands::ids()))->pluck('id', 'slug');
        $html = preg_replace_callback('#<a class="brand-directory-card" href="/brands/([^"]+)".*?</h3>#s',
            fn ($m) => $m[0].(isset($verified[$m[1]]) ? VerifiedBrands::badge() : ''), $html);

        return preg_replace('/\d+(\s+(?:bekannte|known|established)\s+(?:Hersteller|manufacturers))/u', $total.'$1', $html);
    }
}
