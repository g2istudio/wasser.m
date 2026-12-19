<?php

namespace App\Http\Controllers;

use App\Models\Page;
use App\Models\Product;
use App\Models\Redirect;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Serves every public HTML URL. URLs are the same as on the static site:
 * extensionless, "*.html" and "index" redirect permanently to the clean URL.
 */
class PageController extends Controller
{
    public function show(Request $request, string $path = '')
    {
        $path = trim($path, '/');

        if ($path === 'index' || $path === 'index.html') {
            return redirect('/', 301);
        }
        if (str_ends_with($path, '.html')) {
            return redirect('/'.preg_replace('/(^|\/)index\.html$|\.html$/', '$1', $path), 301);
        }
        if ($request->getPathInfo() !== '/' && str_ends_with($request->getPathInfo(), '/')) {
            return redirect('/'.$path, 301);
        }

        if ($redirect = Redirect::where('from_path', $path)->first()) {
            return redirect($redirect->to_path, $redirect->status);
        }

        $page = null;
        if (app()->getLocale() === 'en') {
            // Articles with a separate English page ("articles/x-en").
            $page = Page::where('path', $path === '' ? 'index-en' : $path.'-en')->first();
        }
        $page ??= Page::where('path', $path)->first();

        if (app()->getLocale() === 'en' && preg_match('#^articles/(.+)-en$#', $path, $m)) {
            return redirect('/articles/'.$m[1], 301); // becomes /en/articles/... in LocalizeHtml
        }

        // English twins of German articles live under /en with the German path.
        if ($page && app()->getLocale() === 'de' && $page->locale === 'en' && str_ends_with($path, '-en')
            && Page::where('path', substr($path, 0, -3))->exists()) {
            return redirect('/en/'.substr($path, 0, -3), 301);
        }

        // Unpublished products are visible to admins only, as a marked preview.
        $preview = null;
        if ($page && $page->pageable instanceof Product && $page->pageable->status !== Product::STATUS_PUBLISHED) {
            abort_unless(self::isAdmin(), 404);
            $preview = $page->pageable;
        }
        if ($page) {
            if ($page->raw_html !== null) {
                return new Response($page->raw_html, 200, ['Content-Type' => 'text/html; charset=UTF-8']);
            }

            if ($page->pageable instanceof Product) {
                $page->main_html = self::injectBeforeMainEnd($page->main_html, view('products.extras', ['product' => $page->pageable->load('replacementFilters')])->render());
            }
            if ($page->path === 'compare') {
                $page->main_html = str_replace(['zwei oder drei', 'two or three', 'Select two or three'], ['zwei bis vier', 'two to four', 'Select two to four'], $page->main_html);
            }
            if ($page->path === 'brands' || $page->path === 'brands-en') {
                $page->main_html = \App\Support\BrandGrid::sync($page->main_html);
            }
            if ($page->path === 'products') {
                $page->main_html = \App\Support\CatalogGrid::sync($page->main_html);
            }

            return self::markPreview(response()->view('pages.show', ['page' => $page]), $preview);
        }

        // Products added after the migration (admin panel or import agent)
        // have no legacy page and are rendered from the template.
        if (preg_match('#^products/([a-z0-9-]+)$#', $path, $m)) {
            $query = self::isAdmin() ? Product::query() : Product::published();
            $product = $query->with('brand')->where('slug', $m[1])->firstOrFail();

            return self::markPreview(response()->view('products.show', ['product' => $product]),
                $product->status !== Product::STATUS_PUBLISHED ? $product : null);
        }

        // Brands added by the discovery batches have no legacy page: rendered from the template
        if (preg_match('#^brands/([a-z0-9-]+)$#', $path, $m)) {
            $brand = \App\Models\Brand::public()->where('slug', $m[1])->firstOrFail();
            $products = $brand->products()->published()->with('category')->orderBy('name')->get();
            abort_if($products->isEmpty(), 404);

            return response()->view('brands.show', ['brand' => $brand, 'products' => $products]);
        }

        abort(404);
    }

    private static function isAdmin(): bool
    {
        return (bool) auth()->user()?->is_admin;
    }

    /** Banner, noindex and no caching for an admin preview of an unpublished product. */
    private static function markPreview($response, ?Product $product)
    {
        if (! $product) {
            return $response;
        }
        $html = $response instanceof \Illuminate\Http\Response ? $response->getContent() : (string) $response->render();
        $edit = url('/admin/products/'.$product->id.'/edit');
        $banner = '<div style="position:sticky;top:0;z-index:9999;background:#b45309;color:#fff;padding:10px 16px;font:600 14px/1.4 system-ui,sans-serif;text-align:center">'
            .'Vorschau für Admins: dieses Produkt ist nicht veröffentlicht (Status: '.e($product->status).'). '
            .'<a href="'.e($edit).'" style="color:#fff;text-decoration:underline">Im Admin bearbeiten</a></div>';
        $html = preg_replace('/<body([^>]*)>/i', '<body$1>'.$banner, $html, 1);
        $html = preg_replace('/<head([^>]*)>/i', '<head$1><meta name="robots" content="noindex,nofollow">', $html, 1);

        return new Response($html, 200, [
            'Content-Type' => 'text/html; charset=UTF-8',
            'X-Robots-Tag' => 'noindex, nofollow',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    private static function injectBeforeMainEnd(string $html, string $block): string
    {
        $pos = strripos($html, '</main>');

        return $pos === false ? $html.$block : substr($html, 0, $pos).$block.substr($html, $pos);
    }
}
