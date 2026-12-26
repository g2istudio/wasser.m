<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Page;
use App\Models\Product;
use App\Models\Review;
use App\Support\CategoryPages;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Category landing pages, legal pages, consent and honest numbers. */
class SeoTest extends TestCase
{
    use RefreshDatabase;

    private function product(string $slug, array $data = []): Product
    {
        return Product::create($data + ['slug' => $slug, 'brand_name' => 'Acme', 'name' => 'Osmo '.$slug, 'status' => 'published',
            'price' => 400, 'currency' => 'EUR', 'category_id' => Category::firstOrCreate(['slug' => 'under-sink-ro'], ['name_de' => 'Untertisch', 'name_en' => 'Under-sink RO'])->id]);
    }

    public function test_every_category_page_has_texts_in_both_languages(): void
    {
        foreach (CategoryPages::all() as $key => $page) {
            foreach (['de', 'en'] as $lang) {
                foreach (['name', 'short', 'lead', 'install', 'for'] as $field) {
                    $this->assertNotEmpty($page[$lang][$field] ?? null, "$key $lang $field");
                }
            }
        }
        foreach (CategoryPages::ARTICLES as $keys) {
            foreach ($keys as $key) {
                $this->assertNotNull(CategoryPages::find($key));
            }
        }
    }

    public function test_every_product_category_has_a_page_and_every_page_a_group(): void
    {
        $whole = collect(CategoryPages::all())->reject(fn ($page) => isset($page['pattern']))->flatMap(fn ($page) => $page['categories'])->unique();
        $this->assertEqualsCanonicalizing(array_keys(\App\Support\Taxonomy::CATEGORIES), $whole->values()->all());
        $this->assertEqualsCanonicalizing(array_keys(CategoryPages::all()), collect(CategoryPages::GROUPS)->flatMap(fn ($g) => $g[2])->all());
        $filters = collect(\App\Support\CatalogFilters::GROUPS)->flatMap(fn ($g) => array_keys($g[2]))->all();
        $this->assertSame([], array_diff(array_keys(CategoryPages::TASKS), $filters));
    }

    public function test_category_overview_shows_problems_groups_and_usual_prices(): void
    {
        \App\Support\Taxonomy::ensureCategories();
        $id = fn ($slug) => Category::where('slug', $slug)->value('id');
        foreach ([100, 200, 300, 400, 500, 600, 700, 800, 90000] as $i => $price) {
            $this->product('ro-'.$i, ['category_id' => $id('under-sink-ro'), 'price' => $price]);
        }
        $this->product('tap', ['category_id' => $id('kitchen-water-systems'), 'price' => 900]);
        $this->get('/kategorien')->assertOk()->assertSee('href="/products?filters=limescale"', false)
            ->assertSeeInOrder(['Trinkwasser in der Küche', 'Untertisch-Umkehrosmose', '300 – 700 €', 'Küchen-Wassersysteme', 'Zu wenige Preise bekannt'])
            ->assertDontSee('Ganzes Haus</h2>', false);
        $this->get('/en/kategorien')->assertOk()->assertSee('/en/products?filters=limescale', false)->assertSee('€300 – €700', false)->assertDontSee('Üblicher Preis');
        $this->get('/kategorien/kuechen-wassersysteme')->assertOk()->assertSee('Osmo tap');
    }

    public function test_category_titles_and_descriptions_fit_into_a_search_result(): void
    {
        $seen = [];
        foreach (CategoryPages::all() as $key => $page) {
            foreach (['de', 'en'] as $lang) {
                $title = strtr($page[$lang]['title'], [':n' => '888', ':brands' => '88']);
                $description = strtr($page[$lang]['description'], [':n' => '888', ':brands' => '88']);
                $this->assertLessThanOrEqual(60, mb_strlen($title), $title);
                $this->assertLessThanOrEqual(155, mb_strlen($description), $description);
                $this->assertGreaterThanOrEqual(100, mb_strlen($description), $description);
                $this->assertStringNotContainsString('WASSER.MARKET', $title);
                $seen[] = $title;
                $seen[] = $description;
            }
        }
        $this->assertCount(count($seen), array_unique($seen));
    }

    public function test_category_meta_uses_the_real_numbers_and_devices_link_back(): void
    {
        \App\Support\Taxonomy::ensureCategories();
        $id = fn ($slug) => Category::where('slug', $slug)->value('id');
        $this->product('kanne', ['category_id' => $id('drinking-water-filters'), 'name' => 'Filterkanne Eins']);
        $this->product('kanne-2', ['category_id' => $id('drinking-water-filters'), 'name' => 'Filterkanne Zwei', 'brand_name' => 'Other']);
        $this->product('soft', ['category_id' => $id('water-softeners')]);
        $this->get('/kategorien/kannenfilter')->assertOk()->assertSee('<title>Kannenfilter im Vergleich: 2 Wasserfilter-Kannen</title>', false)
            ->assertSee('content="2 Wasserfilter-Kannen von 2 Marken im Vergleich', false)->assertSee('og:image', false)->assertDontSee(':n ', false);
        $this->get('/en/kategorien/kannenfilter')->assertOk()->assertSee('<title>Water filter jugs compared: 2 models &amp; prices', false);
        $this->get('/products/kanne')->assertOk()->assertSee('href="/kategorien/kannenfilter"', false)->assertSee('"item":"https://wasser.market/kategorien/kannenfilter"', false);
        $this->get('/en/products/soft')->assertOk()->assertSee('href="/en/kategorien/wasserenthaerter"', false)->assertSee('>Water softeners</a>', false);
        $this->get('/kategorien')->assertOk()->assertSee('<title>Wasserfilter-Arten: 3 Kategorien im Vergleich</title>', false)->assertSee('"@type":"ItemList"', false);
        $this->get('/en/kategorien')->assertOk()->assertSee('<title>Types of water filters: 3 categories compared', false);
    }

    public function test_every_category_has_its_own_icon(): void
    {
        $icons = array_map(fn ($key) => view('categories.icon', ['key' => $key])->render(), array_keys(CategoryPages::all()));
        $this->assertNotContains(view('categories.icon', ['key' => 'unknown'])->render(), $icons);
        $this->assertCount(count($icons), array_unique($icons));
    }

    public function test_category_page_lists_devices_and_is_in_the_sitemap(): void
    {
        $slug = CategoryPages::find('untertisch-umkehrosmose')['categories'][0];
        $category = Category::firstOrCreate(['slug' => $slug], ['name_de' => 'Untertisch', 'name_en' => 'Under-sink']);
        $this->product('acme-one', ['category_id' => $category->id]);
        $this->get('/kategorien/untertisch-umkehrosmose')->assertOk()->assertSee('Osmo acme-one')->assertDontSee('wm-title-en', false)
            ->assertSee('<link rel="canonical" href="https://wasser.market/kategorien/untertisch-umkehrosmose">', false);
        $en = $this->get('/en/kategorien/untertisch-umkehrosmose')->assertOk()->assertDontSee('wm-title-en', false)->getContent();
        $this->assertStringContainsString('content="1 reverse osmosis systems for the cupboard', $en);
        $this->get('/kategorien')->assertOk()->assertSee('/kategorien/untertisch-umkehrosmose', false);
        $this->get('/kategorien/unknown')->assertNotFound();
        $this->get('/sitemap.xml')->assertSee('/en/kategorien/untertisch-umkehrosmose</loc>', false)->assertSee('/en/products/acme-one</loc>', false);
    }

    public function test_guides_link_to_devices(): void
    {
        $category = Category::firstOrCreate(['slug' => CategoryPages::find('umkehrosmoseanlagen')['categories'][0]], ['name_de' => 'X', 'name_en' => 'X']);
        $this->product('acme-two', ['category_id' => $category->id]);
        Page::create(['path' => 'articles/tds', 'type' => 'article', 'title' => 'TDS', 'main_html' => '<main><h1>TDS</h1></main>', 'in_sitemap' => true]);
        $this->get('/articles/tds')->assertOk()->assertSee('/products/acme-two', false)->assertSee('/kategorien/umkehrosmoseanlagen', false);
    }

    public function test_legal_pages_name_the_provider_and_hide_missing_data(): void
    {
        config(['wasser.company.owner' => null, 'wasser.company.register' => null, 'wasser.company.eu_representative' => null]);
        $this->get('/impressum')->assertOk()->assertSee('Yoodo Marketplace Inc.')->assertSee('support@yoodo.ph')->assertDontSee('Inhaber/in')->assertDontSee('Registereintrag');
        $this->get('/en/datenschutz')->assertOk()->assertSee('Privacy policy')->assertSee('Yoodo Marketplace Inc.')->assertDontSee('Art. 27');
        config(['wasser.company.owner' => 'Test Owner', 'wasser.company.register' => 'DTI 1']);
        $this->get('/impressum')->assertSee('Inhaber/in: Test Owner')->assertSee('DTI 1');
    }

    public function test_analytics_is_never_loaded_by_the_page_itself(): void
    {
        config(['wasser.gtag_id' => 'G-TEST']);
        foreach (['/', '/impressum', '/en'] as $url) {
            $this->get($url)->assertOk()->assertDontSee('googletagmanager', false)->assertSee('/assets/consent.js', false)
                ->assertSee('data-gtag="G-TEST"', false)->assertSee('data-consent-open', false)->assertSee('/impressum', false);
        }
    }

    public function test_home_and_community_show_only_real_numbers_and_reviews(): void
    {
        $p = $this->product('acme-three');
        $this->get('/')->assertOk()->assertSee('<b>1</b><span>Produktmodelle', false)->assertDontSee('Nutzerbewertungen');
        $this->get('/community')->assertOk()->assertSee('noch keine veröffentlichten Bewertungen')->assertDontSee('24.518');
        Review::create(['product_id' => $p->id, 'author' => 'Kim', 'rating' => 4, 'body' => 'Läuft seit einem Jahr gut.', 'status' => 'approved']);
        Review::create(['product_id' => $p->id, 'author' => 'Lee', 'rating' => 1, 'body' => 'Noch nicht geprüft.', 'status' => 'pending']);
        $this->get('/community')->assertSee('Läuft seit einem Jahr gut.')->assertDontSee('Noch nicht geprüft.');
    }

    public function test_sample_reviews_and_ratings_are_removed_from_stored_pages(): void
    {
        $p = $this->product('acme-four');
        Page::create(['path' => 'products/acme-four', 'type' => 'product', 'title' => 'Four', 'in_sitemap' => true, 'pageable_type' => $p->getMorphClass(), 'pageable_id' => $p->id,
            'head_html' => '<script type="application/ld+json">{"@type":"Product","name":"Four","aggregateRating":{"@type":"AggregateRating","ratingValue":"5","reviewCount":"5"},"url":"x"}</script>',
            'main_html' => '<main><h1>Four</h1><div class="rating">★★★★★ 5,0 · 5 Bewertungen</div><section class="sample-reviews"><p>Beispielprofil A</p></section></main>']);
        $this->get('/products/acme-four')->assertOk()->assertDontSee('aggregateRating', false)->assertDontSee('Beispielprofil A')->assertDontSee('5 Bewertungen');
        $en = $this->get('/en/products/acme-four')->assertOk()->getContent();
        $this->assertStringNotContainsString('wm-description-en', $en);
    }

    public function test_german_brand_text_is_not_used_as_english_description(): void
    {
        $brand = \App\Models\Brand::create(['name' => 'Acme', 'slug' => 'acme-b', 'description_en' => 'Anbieter von Filtern und Anlagen.']);
        $this->assertStringContainsString('water treatment systems', \App\Support\EnglishText::brand($brand));
        $brand->description_en = 'Maker of compact filters.';
        $this->assertSame('Maker of compact filters.', \App\Support\EnglishText::brand($brand));
    }
}
