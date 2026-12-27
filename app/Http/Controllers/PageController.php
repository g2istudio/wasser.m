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
        // "/products/products/x": a relative link followed from "/products/" (old static site)
        $collapsed = preg_replace('#^([a-z0-9-]+)/(?:\1/)+#', '$1/', $path);
        if ($collapsed !== $path) {
            return redirect('/'.$collapsed, 301);
        }

        // Home is a template with live numbers (community: CommunityController). The migrated pages held sample reviews and invented figures.
        if ($path === '') {
            return self::home();
        }
        if (str_starts_with($path, 'community/')) {
            return redirect('/community', 301);
        }
        if ($path === 'hydrogen-bottles') {
            return redirect(\App\Support\CategoryPages::url('wasserstoffflaschen'), 301);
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
            if (! self::canPreview($page->pageable)) {
                return self::fallback($path) ?? self::notFound();
            }
            $preview = $page->pageable;
        }
        // The brand maintains this product, or data was added after the migration: the page comes from the database,
        // the stored guide and knowledge links stay.
        if ($page && $page->raw_html === null && $page->pageable instanceof Product
            && ($page->pageable->hasBrandContent() || $page->pageable->outgrewPage((string) $page->main_html))) {
            preg_match_all('#<section class="(?:panel product-knowledge-links|[^"]*product-seo-guide[^"]*)"[^>]*>.*?</section>#s', (string) $page->main_html, $links);

            return self::markPreview(response()->view('products.show', [
                'product' => $page->pageable->load('brand', 'category', 'replacementFilters', 'spareParts'), 'knowledgeLinks' => implode('', $links[0])]), $preview);
        }
        // a stored brand page whose products are all hidden: 302, they may be published again
        if ($page && preg_match('#^brands/([a-z0-9-]+?)(-en)?$#', $page->path, $bm)
            && \App\Models\Brand::where('slug', $bm[1])->whereDoesntHave('products', fn ($q) => $q->published())->exists()) {
            return redirect('/brands', 302);
        }
        // The brand maintains its profile: German and English come from the database.
        if ($page && $page->raw_html === null && preg_match('#^brands/([a-z0-9-]+?)(-en)?$#', $page->path, $bm)
            && ($brand = \App\Models\Brand::public()->where('slug', $bm[1])->whereNotNull('portal_edited_at')->first())) {
            return self::brandPage($brand);
        }
        if ($page) {
            if ($page->raw_html !== null) {
                return new Response(preg_replace('#<script\b[^>]*googletagmanager[^>]*></script>\s*(?:<script>.*?</script>)?#s', '', $page->raw_html), 200, ['Content-Type' => 'text/html; charset=UTF-8']);
            }

            if ($page->pageable instanceof Product) {
                $page->main_html = self::injectBeforeMainEnd($page->main_html, view('products.extras', ['product' => $page->pageable->load('brand', 'category', 'replacementFilters', 'spareParts')])->render());
            }
            if ($page->path === 'compare') {
                $page->main_html = str_replace(['zwei oder drei', 'two or three', 'Select two or three'], ['zwei bis vier', 'two to four', 'Select two to four'], $page->main_html);
            }
            if (preg_match('#^brands/([a-z0-9-]+?)(-en)?$#', $page->path, $bm)
                && ($brand = $page->pageable instanceof \App\Models\Brand ? $page->pageable : \App\Models\Brand::where('slug', $bm[1])->first())) {
                $page->main_html = \App\Support\BrandGrid::syncBrandPage($page->main_html, $brand);
            }
            if ($page->path === 'brands' || $page->path === 'brands-en') {
                $page->main_html = \App\Support\BrandGrid::sync($page->main_html);
            }
            if ($page->path === 'products') {
                $page->main_html = \App\Support\CatalogGrid::cached($page->main_html);
            }

            if ($page->pageable instanceof Product) {
                $page->main_html = \App\Support\BrandLogo::productPage($page->main_html, $page->pageable->brand);
                [$page->main_html, $page->head_html] = \App\Support\LivePrices::productPage($page->pageable, $page->main_html, $page->head_html);
            }
            [$page->main_html, $page->head_html] = \App\Support\SampleContent::strip((string) $page->main_html, (string) $page->head_html);
            if (preg_match('#^articles/(.+?)(-en)?$#', $page->path, $am)) {
                $page->main_html = self::injectBeforeMainEnd($page->main_html, \App\Support\Contaminants::articleBlock($am[1]).\App\Support\CategoryPages::articleBlock($am[1]));
            }
            if ($page->path === 'knowledge' || $page->path === 'knowledge-en') {
                $page->main_html = self::injectBeforeMainEnd($page->main_html, view('contaminants.article-block', ['keys' => array_keys(\App\Support\Contaminants::all()), 'method' => null, 'all' => true])->render());
            }
            $page->main_html = \App\Support\LivePrices::cards($page->main_html);
            // stored legacy links "products/x" break on "/products/" (-> /products/products/x): make them absolute
            $page->main_html = preg_replace('#\b(href|src)="(?!/|https?:|mailto:|tel:|\#|data:)(products|brands|articles|assets|compare|knowledge|technologies|finder|community|professionals)\b#', '$1="/$2', $page->main_html);

            return self::markPreview(response()->view('pages.show', ['page' => $page]), $preview);
        }

        // Products added after the migration (admin panel or import agent)
        // have no legacy page and are rendered from the template.
        if (preg_match('#^products/([a-z0-9-]+)$#', $path, $m)) {
            $product = Product::with('brand')->where('slug', $m[1])->first();
            if (! $product || ($product->status !== Product::STATUS_PUBLISHED && ! self::canPreview($product))) {
                return self::fallback($path) ?? self::notFound();
            }

            $response = response()->view('products.show', ['product' => $product]);
            if ($product->needs_check) {
                $response->header('X-Robots-Tag', 'noindex');
            }

            return self::markPreview($response, $product->status !== Product::STATUS_PUBLISHED ? $product : null);
        }

        // Brands added by the discovery batches have no legacy page: rendered from the template
        if (preg_match('#^brands/([a-z0-9-]+)$#', $path, $m)) {
            $brand = \App\Models\Brand::public()->where('slug', $m[1])->first();
            if (! $brand || ! $brand->products()->published()->exists()) {
                return self::fallback($path) ?? self::notFound();
            }

            return self::brandPage($brand);
        }

        return self::fallback($path) ?? self::notFound();
    }

    private static function home()
    {
        $products = Product::confirmed();

        return response()->view('home', [
            'productCount' => (clone $products)->count(),
            'brandCount' => \App\Models\Brand::public()->whereHas('products', fn ($q) => $q->published())->count(),
            'pricedCount' => (clone $products)->whereNotNull('price')->count(),
            'counts' => $counts = \App\Support\CategoryPages::counts(),
            'featured' => collect(['umkehrosmoseanlagen', 'trinkwasserfilter', 'wasserenthaerter', 'wasserspender'])
                ->filter(fn ($key) => isset($counts[$key]))->map(fn ($key) => \App\Support\CategoryPages::products($key)->first())->filter()->unique('id')->values(),
            'pairs' => VersusController::indexablePairs()->take(6),
            'reviews' => self::latestReviews(3),
        ]);
    }

    private static function latestReviews(int $limit)
    {
        return \App\Models\Review::own()->approved()->whereNotNull('body')->whereHas('product', fn ($q) => $q->published())
            ->with('product.brand')->latest()->limit($limit)->get();
    }

    /** Page with search and categories, status 404: search engines drop addresses that never had a page. */
    public static function notFound(): Response
    {
        return new Response(view('errors.404')->render(), 404, ['Content-Type' => 'text/html; charset=UTF-8']);
    }

    /**
     * Old, hidden or mistyped addresses with a clear successor redirect to it.
     * A hidden product goes to its brand or the catalogue with 302, because it may be published later.
     * Everything else is null: 404.
     */
    private static function fallback(string $path): ?\Illuminate\Http\RedirectResponse
    {
        if (preg_match('#^products/([a-z0-9-]+)$#', $path, $m)) {
            $slug = $m[1];
            $hidden = Product::where('slug', $slug)->first();
            if ($hidden) {
                $brand = $hidden->brand;
                $to = $brand && $brand->discovery_status === null && $brand->products()->published()->exists() ? '/brands/'.$brand->slug : '/products';

                return redirect($to, 302);
            }
            // renamed card: same brand prefix and the longest common start of the slug
            $best = null;
            $bestLen = 0;
            foreach (Product::published()->where('slug', 'like', explode('-', $slug)[0].'-%')->pluck('slug') as $candidate) {
                $len = strlen($candidate) <= strlen($slug) && str_starts_with($slug, $candidate) ? strlen($candidate)
                    : (str_starts_with($candidate, $slug) ? strlen($slug) : 0);
                if ($len > $bestLen) {
                    [$best, $bestLen] = [$candidate, $len];
                }
            }

            return $best && $bestLen >= max(8, (int) (strlen($slug) * 0.6)) ? redirect('/products/'.$best, 301) : null;
        }
        // "/vergleich/one-product" (no "-vs-"): the product itself
        if (preg_match('#^vergleich/([a-z0-9-]+)$#', $path, $m)) {
            return Product::published()->where('slug', $m[1])->exists() ? redirect('/products/'.$m[1], 301) : null;
        }
        // a known brand without public products
        if (preg_match('#^brands/([a-z0-9-]+)$#', $path, $m) && \App\Models\Brand::where('slug', $m[1])->exists()) {
            return redirect('/brands', 302);
        }

        return in_array($path, ['articles', 'ratgeber'], true) ? redirect('/knowledge', 301) : null;
    }

    private static function brandPage(\App\Models\Brand $brand)
    {
        return response()->view('brands.show', ['brand' => $brand,
            'products' => $brand->products()->published()->with('category')->orderBy('name')->get()]);
    }

    /** Admins see every unpublished product, brand accounts those of their own brands. */
    private static function canPreview(Product $product): bool
    {
        $user = auth()->user();

        return $user && ($user->is_admin || in_array((int) $product->brand_id, $user->brandIds(), true));
    }

    /** Banner, noindex and no caching for a preview of an unpublished product. */
    private static function markPreview($response, ?Product $product)
    {
        if (! $product) {
            return $response;
        }
        $html = $response instanceof \Illuminate\Http\Response ? $response->getContent() : (string) $response->render();
        $admin = (bool) auth()->user()?->is_admin;
        $edit = url(($admin ? '/admin' : '/brand-portal').'/products/'.$product->id.'/edit');
        $banner = '<div style="position:sticky;top:0;z-index:9999;background:#b45309;color:#fff;padding:10px 16px;font:600 14px/1.4 system-ui,sans-serif;text-align:center">'
            .($admin ? 'Vorschau für Admins: dieses Produkt ist nicht veröffentlicht (Status: '.e($product->status).'). '
                : 'Vorschau: dieses Produkt ist noch nicht öffentlich / Preview: this product is not public. ')
            .'<a href="'.e($edit).'" style="color:#fff;text-decoration:underline">'.($admin ? 'Im Admin bearbeiten' : 'Bearbeiten / Edit').'</a></div>';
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
