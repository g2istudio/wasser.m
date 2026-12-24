<?php

namespace App\Console\Commands;

use App\Models\Brand;
use App\Models\Category;
use App\Models\Page;
use App\Models\Product;
use App\Models\Redirect;
use App\Models\Review;
use App\Support\LegacyPageParser;
use Illuminate\Console\Command;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\Finder\Finder;

class ImportLegacy extends Command
{
    protected $signature = 'wasser:import-legacy {--path= : Folder with the legacy static site (default: ./legacy)}';

    protected $description = 'Import the legacy static site (data/*.json and HTML pages) into the database. Safe to run repeatedly.';

    private string $root;

    /** @var array<string,int> lower-cased brand name/slug => id */
    private array $brandIndex = [];

    public function handle(LegacyPageParser $parser): int
    {
        $this->root = rtrim($this->option('path') ?: base_path('legacy'), '/');
        if (! is_dir($this->root.'/data')) {
            $this->error("Legacy data folder not found in {$this->root}");

            return self::FAILURE;
        }

        DB::transaction(function () use ($parser) {
            $this->importCategories();
            $this->importBrands();
            $this->importProducts();
            $this->importCompareCards();
            $this->importReviews();
            $this->importPages($parser);
        });
        $this->call('wasser:normalize-categories');

        $this->table(['Table', 'Rows'], collect([
            'categories' => Category::count(), 'brands' => Brand::count(), 'products' => Product::count(),
            'reviews' => Review::count(), 'pages' => Page::count(), 'redirects' => Redirect::count(),
        ])->map(fn ($n, $t) => [$t, $n])->values());

        return self::SUCCESS;
    }

    private function json(string $file): array
    {
        return json_decode(file_get_contents($this->root.'/data/'.$file), true, flags: JSON_THROW_ON_ERROR);
    }

    private function importCategories(): void
    {
        \App\Support\Taxonomy::ensureCategories();
    }

    private function importBrands(): void
    {
        $additions = $this->json('catalog-additions.json')['brands'] ?? [];
        $brands = collect($this->json('brands.json'))->keyBy('slug');
        foreach ($additions as $b) {
            if (! $brands->has($b['slug'])) {
                $b['description_de'] ??= $b['description'] ?? null;
                $brands[$b['slug']] = $b;
            }
        }

        $known = ['slug', 'name', 'country', 'founded', 'website', 'group', 'description_de', 'description_en', 'rating', 'logo'];
        foreach ($brands as $b) {
            $edited = Brand::where('slug', $b['slug'])->whereNotNull('portal_edited_at')->first();
            $brand = $edited ?? Brand::updateOrCreate(['slug' => $b['slug']], [
                'name' => $b['name'],
                'country' => $b['country'] ?? null,
                'founded' => is_numeric($b['founded'] ?? null) ? (int) $b['founded'] : null,
                'website' => $b['website'] ?? null,
                'group' => $b['group'] ?? null,
                'description_de' => $b['description_de'] ?? null,
                'description_en' => $b['description_en'] ?? null,
                'rating' => is_numeric($b['rating'] ?? null) ? $b['rating'] : null,
                'logo' => $b['logo'] ?? null,
                'extra' => Arr::except($b, array_merge($known, ['description', 'products_count'])) ?: null,
            ]);
            $this->brandIndex[mb_strtolower($brand->slug)] = $brand->id;
            $this->brandIndex[mb_strtolower($brand->name)] ??= $brand->id;
        }
    }

    private function importProducts(): void
    {
        $products = collect($this->json('products.json'))->keyBy('slug');
        foreach ($this->json('catalog-additions.json')['products'] ?? [] as $p) {
            if (isset($p['slug']) && ! $products->has($p['slug'])) {
                $products[$p['slug']] = $p;
            }
        }

        $known = ['id', 'slug', 'brand', 'brandSlug', 'name', 'category', 'price', 'currency', 'rating', 'reviews',
            'image', 'featured', 'specs', 'source', 'url', 'summary'];

        foreach ($products as $p) {
            $brandId = $this->brandIndex[mb_strtolower($p['brandSlug'] ?? '')]
                ?? $this->brandIndex[mb_strtolower($p['brand'] ?? '')]
                ?? $this->brandIndex[Str::slug($p['brand'] ?? '')] ?? null;

            $current = Product::where('slug', $p['slug'])->first();
            if ($current && ($current->brand_fields || $current->status === Product::STATUS_WITHDRAWN)) {
                continue; // maintained in the brand portal
            }
            Product::updateOrCreate(['slug' => $p['slug']], [
                'legacy_id' => $p['id'] ?? null,
                'brand_id' => $brandId,
                'brand_name' => $p['brand'] ?? '',
                'category_label' => $p['category'] ?? null,
                'name' => $p['name'],
                'summary' => $p['summary'] ?? null,
                'price' => is_numeric($p['price'] ?? null) ? $p['price'] : null,
                'currency' => $p['currency'] ?? 'EUR',
                // the static site showed sample ratings: only reviews from the site itself count
                'rating' => $current?->rating,
                'reviews_count' => $current?->reviews_count ?? 0,
                // Keep images already moved to our own storage (wasser:localize-images).
                'image' => str_starts_with((string) $current?->image, 'storage/') ? $current->image : ($p['image'] ?? null),
                'featured' => (bool) ($p['featured'] ?? false),
                'source_url' => $p['source'] ?? ($p['url'] ?? null),
                'specs' => $p['specs'] ?? ($p['specifications'] ?? null),
                'extra' => Arr::except($p, $known) ?: null,
                'status' => Product::STATUS_PUBLISHED,
            ]);
        }
    }

    /** Product cards used by search, listing filters and the comparison (formerly embedded in app.js). */
    private function importCompareCards(): void
    {
        if (! is_file($this->root.'/data/compare-cards.json')) {
            return;
        }
        $seen = [];
        foreach ($this->json('compare-cards.json') as $position => $card) {
            $slug = basename($card['url'] ?? '');
            if (isset($seen[$slug]) || ! ($product = Product::where('slug', $slug)->first())) {
                continue;
            }
            $seen[$slug] = true;
            $product->extra = array_merge($product->extra ?? [], ['compare_card' => $card, 'compare_order' => $position]);
            $product->save();
        }
    }

    private function importReviews(): void
    {
        $bySlugOrId = Product::all(['id', 'slug', 'legacy_id']);
        foreach ($this->json('reviews.json') as $r) {
            $product = $bySlugOrId->firstWhere('legacy_id', $r['product_id']) ?? $bySlugOrId->firstWhere('slug', $r['product_id']);
            if (! $product) {
                $this->warn("Review {$r['id']}: product {$r['product_id']} not found");

                continue;
            }
            Review::updateOrCreate(['legacy_id' => $r['id']], [
                'product_id' => $product->id,
                'author' => $r['author'],
                'country' => $r['country'] ?? null,
                'rating' => $r['rating'],
                'title' => $r['title'] ?? null,
                'body' => $r['body'] ?? null,
                'helpful' => $r['helpful'] ?? 0,
                'verified' => (bool) ($r['verified'] ?? false),
                'status' => 'approved',
            ]);
        }
    }

    private function importPages(LegacyPageParser $parser): void
    {
        $sitemap = [];
        if (is_file($this->root.'/sitemap.xml')) {
            preg_match_all('#<loc>https?://[^/]+/?(.*?)</loc>\s*<lastmod>(.*?)</lastmod>#', file_get_contents($this->root.'/sitemap.xml'), $mm, PREG_SET_ORDER);
            foreach ($mm as $m) {
                $sitemap[$m[1]] = $m[2];
            }
        }

        $products = Product::pluck('id', 'slug');
        $brands = Brand::pluck('id', 'slug');
        $finder = Finder::create()->files()->in($this->root)->name('*.html')->notPath('scripts')->sortByName();

        foreach ($finder as $file) {
            $rel = str_replace('\\', '/', $file->getRelativePathname());
            $path = preg_replace('/(^|\/)index$/', '', preg_replace('/\.html$/', '', $rel));
            $data = $parser->parse($file->getContents(), $rel);

            if ($data['redirect_to']) {
                Redirect::updateOrCreate(['from_path' => $path], ['to_path' => $data['redirect_to'], 'status' => 301]);
                Page::where('path', $path)->delete();

                continue;
            }

            [$type, $pageable] = $this->classify($path, $products, $brands);

            Page::updateOrCreate(['path' => $path], [
                'locale' => $data['locale'],
                'type' => $type,
                'title' => $data['title'],
                'description' => $data['description'],
                'head_html' => $data['head_html'] ?? null,
                'stylesheets' => $data['stylesheets'] ?? null,
                'body_attrs' => $data['body_attrs'] ?? null,
                'topbar_tagline' => $data['topbar_tagline'] ?? null,
                'main_html' => $data['main_html'] ?? null,
                'tail_html' => $data['tail_html'] ?? null,
                'raw_html' => $data['raw_html'],
                'in_sitemap' => array_key_exists($path, $sitemap),
                'lastmod' => $sitemap[$path] ?? null,
                'pageable_type' => $pageable ? $pageable[0] : null,
                'pageable_id' => $pageable ? $pageable[1] : null,
            ]);
        }
    }

    private function classify(string $path, $products, $brands): array
    {
        $segments = explode('/', $path);
        if (count($segments) === 2) {
            [$section, $slug] = $segments;

            return match ($section) {
                'products' => ['product', isset($products[$slug]) ? [Product::class, $products[$slug]] : null],
                'brands' => ['brand', isset($brands[$slug]) ? [Brand::class, $brands[$slug]] : null],
                'articles' => ['article', null],
                'professionals' => ['professional', null],
                default => [$section, null],
            };
        }
        if (count($segments) === 3) {
            return ['community-review', null];
        }

        return [$path === '' ? 'home' : 'section', null];
    }
}
