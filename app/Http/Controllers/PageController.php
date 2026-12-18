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

        if ($page && $page->pageable instanceof Product && $page->pageable->status !== Product::STATUS_PUBLISHED) {
            abort(404);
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
            if ($page->path === 'products') {
                $page->main_html = \App\Support\CatalogGrid::sync($page->main_html);
            }

            return response()->view('pages.show', ['page' => $page]);
        }

        // Products added after the migration (admin panel or import agent)
        // have no legacy page and are rendered from the template.
        if (preg_match('#^products/([a-z0-9-]+)$#', $path, $m)) {
            $product = Product::published()->with('brand')->where('slug', $m[1])->firstOrFail();

            return response()->view('products.show', ['product' => $product]);
        }

        abort(404);
    }

    private static function injectBeforeMainEnd(string $html, string $block): string
    {
        $pos = strripos($html, '</main>');

        return $pos === false ? $html.$block : substr($html, 0, $pos).$block.substr($html, $pos);
    }
}
