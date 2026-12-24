<?php

namespace App\Support;

use App\Models\Brand;

/**
 * The logo shown for a brand. public/assets/brands/logos/{slug}.webp holds the official logo on a
 * uniform transparent 720x300 canvas, so all logos appear equally large; a logo uploaded in the
 * brand portal wins. To add or correct a logo, put the file there under the brand's slug.
 */
class BrandLogo
{
    /** Stored favicons below this width would be tiny or blurred: the brand name is shown instead. */
    private const MIN_WIDTH = 96;

    public static function path(string $slug): ?string
    {
        $path = 'assets/brands/logos/'.$slug.'.webp';

        return is_file(public_path($path)) ? $path : null;
    }

    public static function url(Brand $brand): ?string
    {
        if (self::uploaded($brand)) {
            return asset_url($brand->logo);
        }
        if ($path = self::path($brand->slug)) {
            return '/'.$path;
        }

        return $brand->logo && self::usable($brand->logo) ? asset_url($brand->logo) : null;
    }

    /** Image, or the brand name where no usable logo exists. */
    public static function html(Brand $brand): string
    {
        return self::markup(self::url($brand), $brand->name);
    }

    /** Replaces the logos in the stored directory cards ("/brands"). */
    public static function cards(string $html): string
    {
        return preg_replace_callback(
            '#(<a class="brand-directory-card" href="/brands/([a-z0-9-]+)"[^>]*>\s*)<div class="brand-logo-wrap[^"]*">\s*(<img [^>]*>)\s*</div>#',
            fn ($m) => $m[1].'<div class="brand-logo-wrap">'.self::stored($m[2], $m[3]).'</div>',
            $html
        );
    }

    /** Replaces the logo in the head of a stored brand page. */
    public static function brandPage(string $html, Brand $brand): string
    {
        return preg_replace_callback(
            '#<div class="(brand-(?:hero|profile)-logo)[^"]*">\s*(<img [^>]*>)\s*</div>#',
            fn ($m) => '<div class="'.$m[1].'">'.self::stored($brand->slug, $m[2]).'</div>',
            $html
        );
    }

    /** Replaces the small brand logo above the name on a stored product page. */
    public static function productPage(string $html, ?Brand $brand): string
    {
        if (! $brand || ! ($url = self::url($brand))) {
            return $html;
        }

        // stored pages without any brand logo get it above the name
        if (! preg_match('#<img [^>]*assets/brands/#', $html)) {
            return preg_replace('#<div class="device-info">#', '$0'.self::productLink($brand, $url), $html, 1);
        }

        return preg_replace(
            '#(<a href="[^"]*brands/'.preg_quote($brand->slug, '#').'">\s*<img )src="[^"]*assets/brands/[^"]*"([^>]*?)max-width:150px;max-height:55px#',
            '${1}src="'.e($url).'"${2}max-width:180px;max-height:75px',
            $html
        );
    }

    /** Logo above the product name, linked to the brand. */
    public static function productLink(Brand $brand, string $url): string
    {
        return '<a href="/brands/'.e($brand->slug).'"><img src="'.e($url).'" alt="'.e($brand->name)
            .' Logo" loading="lazy" style="display:block;max-width:180px;max-height:75px;margin-bottom:12px"></a>';
    }

    private static function stored(string $slug, string $img): string
    {
        $name = preg_match('/ alt="([^"]*?)(?: Logo)?"/', $img, $m) ? html_entity_decode($m[1], ENT_QUOTES) : $slug;
        if ($path = self::path($slug)) {
            return self::markup('/'.$path, $name);
        }
        $src = preg_match('/ src="([^"]*)"/', $img, $m) ? preg_replace('#^(?:\.\./)+#', '/', html_entity_decode($m[1])) : '';

        return self::usable($src) ? $img : self::markup(null, $name);
    }

    private static function markup(?string $url, string $name): string
    {
        return $url
            ? '<img src="'.e($url).'" alt="'.e($name).' Logo" loading="lazy" decoding="async">'
            : '<span class="brand-logo-text">'.e($name).'</span>';
    }

    /** Uploads carry a random suffix (BrandCatalog::updateBrand). */
    private static function uploaded(Brand $brand): bool
    {
        return $brand->portal_edited_at && $brand->logo
            && preg_match('#(^|/)media/brands/'.preg_quote($brand->slug, '#').'-[a-z0-9]{6}\.webp$#', $brand->logo);
    }

    /** Local file that is large enough; SVG files always are. */
    private static function usable(string $path): bool
    {
        $path = ltrim((string) parse_url($path, PHP_URL_PATH), '/');
        $file = str_contains($path, '..') ? '' : public_path($path);
        if (! preg_match('#(^|/)(assets|media)/brands/#', $path) || ! is_file($file)) { // a product photo is no logo
            return false;
        }

        return str_ends_with(strtolower($file), '.svg') || ((@getimagesize($file) ?: [0])[0] >= self::MIN_WIDTH);
    }
}
