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
    public static function countryName(?string $country): ?string
    {
        return $country ? (self::COUNTRIES[strtoupper($country)][1] ?? $country) : null;
    }

    public static function sync(string $html): string
    {
        $brands = Brand::public()->withCount(['products' => fn ($q) => $q->published()])->orderBy('name')->get()
            ->filter(fn (Brand $b) => $b->products_count > 0)
            ->reject(fn (Brand $b) => str_contains($html, 'href="/brands/'.$b->slug.'"'));
        if ($brands->isEmpty()) {
            return $html;
        }
        $cards = $brands->map(function (Brand $b) {
            $code = strtoupper((string) $b->country);
            [$en, $de] = self::COUNTRIES[$code] ?? [mb_strtolower((string) $b->country), (string) $b->country];
            $one = $b->products_count === 1;
            $metaDe = trim($de.' · '.$b->products_count.' '.($one ? 'Modell' : 'Modelle'), ' ·');
            $metaEn = trim(ucwords($en).' · '.$b->products_count.' '.($one ? 'model' : 'models'), ' ·');

            return '<a class="brand-directory-card" href="/brands/'.e($b->slug).'" data-brand-name="'.e(mb_strtolower($b->name)).'" data-brand-country="'.e($en).'">'
                .'<div class="brand-logo-wrap"><span class="brand-logo-text">'.e($b->name).'</span></div>'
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

        return preg_replace('/\d+(\s+(?:bekannte|known|established)\s+(?:Hersteller|manufacturers))/u', $total.'$1', $html);
    }
}
