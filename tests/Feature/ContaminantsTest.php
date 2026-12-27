<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Page;
use App\Models\Product;
use App\Support\CatalogFilters;
use App\Support\CategoryPages;
use App\Support\Contaminants;
use App\Support\Removal;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Reference of water contaminants: /schadstoffe. */
class ContaminantsTest extends TestCase
{
    use RefreshDatabase;

    private function product(string $slug, string $category, array $data = []): Product
    {
        return Product::create($data + ['slug' => $slug, 'brand_name' => 'Acme '.$slug, 'name' => 'Osmo '.$slug, 'status' => 'published', 'price' => 400, 'currency' => 'EUR',
            'category_id' => Category::firstOrCreate(['slug' => $category], ['name_de' => $category, 'name_en' => $category])->id]);
    }

    public function test_every_entry_is_complete_and_points_to_existing_things(): void
    {
        $seen = [];
        $filters = collect(CatalogFilters::GROUPS)->flatMap(fn ($g) => array_keys($g[2]))->all();
        foreach (Contaminants::all() as $key => $c) {
            $this->assertMatchesRegularExpression('/^[spn]{6}$/', $c['methods'], $key);
            $this->assertNotEmpty($c['sources'], $key);
            $this->assertSame([], array_diff($c['sources'], array_keys(Contaminants::SOURCES)), $key);
            $this->assertSame([], array_diff($c['related'], array_keys(Contaminants::all())), $key);
            $this->assertNotContains($key, $c['related']);
            $this->assertArrayHasKey('devices', $c);
            foreach (['key', 'wide'] as $rule) {
                $this->assertTrue(! isset($c['devices'][$rule]) || isset(Removal::SUBSTANCES[$c['devices'][$rule]]), "$key $rule");
            }
            $this->assertTrue(! isset($c['filter']) || in_array($c['filter'], $filters, true), $key);
            $this->assertTrue(! isset($c['link']) || CategoryPages::find($c['link']) !== null, $key);
            foreach ($c['limits'] as $l) {
                $this->assertArrayHasKey($l[0], Contaminants::KINDS);
            }
            foreach (['de', 'en'] as $lang) {
                app()->setLocale($lang);
                $text = Contaminants::text($key);
                foreach (['name', 'short', 'lead', 'source', 'health', 'filter', 'act'] as $field) {
                    $this->assertNotEmpty($text[$field] ?? null, "$key $lang $field");
                }
                $this->assertNotEmpty($text['faq'], "$key $lang");
                $this->assertLessThanOrEqual(62, mb_strlen($text['title']), $text['title']);
                $this->assertLessThanOrEqual(165, mb_strlen($text['lead']), "$key $lang: ".mb_strlen($text['lead']));
                $this->assertGreaterThanOrEqual(90, mb_strlen($text['lead']), "$key $lang");
                array_push($seen, $lang.$text['title'], $lang.$text['lead']);
            }
        }
        $this->assertCount(count($seen), array_unique($seen));
        $this->assertSame([], array_diff(Contaminants::REMOVAL_PAGES, array_keys(Contaminants::all())));
        $this->assertSame([], array_diff(array_keys(Contaminants::REMOVAL_PAGES), array_keys(Removal::SUBSTANCES)));
    }

    public function test_every_page_opens_in_both_languages(): void
    {
        foreach (array_keys(Contaminants::all()) as $key) {
            $this->get('/schadstoffe/'.$key)->assertOk()->assertSee('Quellen')->assertDontSee('What helps against it');
            $this->get('/en/schadstoffe/'.$key)->assertOk()->assertSee('Sources')->assertDontSee('Was hilft dagegen');
        }
        $this->get('/schadstoffe/unbekannt')->assertNotFound();
    }

    public function test_the_next_limit_takes_over_on_its_day(): void
    {
        $this->travelTo('2028-01-11 12:00');
        $this->assertSame(['10 µg/l', '5 µg/l'], array_column(Contaminants::limits('blei'), 'value'));
        $this->assertNotNull(Contaminants::limits('blei')[1]['from']);
        $this->travelTo('2028-01-12 00:30');
        $this->assertSame(['5 µg/l'], array_column(Contaminants::limits('blei'), 'value'));
        $this->assertNull(Contaminants::limits('blei')[0]['from']);
        $this->assertSame(0.005, Contaminants::checkable('blei')['blei'][1]);
    }

    public function test_devices_named_by_the_manufacturer_come_first(): void
    {
        $this->product('plain', 'under-sink-ro');
        $this->product('rate', 'drinking-water-filters', ['price' => null, 'care' => ['removes' => ['lead' => 'bis zu 99,1 %']]]);
        $this->product('named', 'drinking-water-filters', ['care' => ['removes_named' => ['lead']]]);
        $this->product('metals', 'drinking-water-filters', ['care' => ['removes_named' => ['heavy_metals']]]);
        $this->product('other', 'drinking-water-filters');
        $this->product('shower', 'drinking-water-filters', ['name' => 'Duschfilter', 'care' => ['removes_named' => ['lead']]]);
        $this->product('hidden', 'under-sink-ro', ['status' => 'review']);
        $found = Contaminants::devices('blei');
        $slugs = array_map(fn ($d) => Product::find($d['id'])->slug, $found['devices']);
        $this->assertSame(['rate', 'named'], array_slice($slugs, 0, 2));
        $this->assertEqualsCanonicalizing(['rate', 'named', 'plain', 'metals'], $slugs);
        $this->assertSame(['rate', 'named'], array_slice(array_column($found['devices'], 'state'), 0, 2));
        $this->assertSame([2, 4], [$found['stated'], $found['total']]);
        $this->get('/schadstoffe/blei')->assertOk()->assertSee('Hersteller: bis zu 99,1 %')->assertSee('Bei 2 von 4 passenden Geräten');
        $this->get('/en/schadstoffe/blei')->assertOk()->assertSee('Manufacturer: up to 99.1 %')->assertSee('/en/products/rate', false);
        $this->get('/schadstoffe/uran')->assertOk()->assertSee('passende Technik, keine Angabe zu diesem Stoff');
        $this->get('/schadstoffe/legionellen')->assertOk()->assertDontSee('id="geraete"', false);
    }

    public function test_overview_search_sitemap_and_links_from_other_pages(): void
    {
        $this->get('/schadstoffe')->assertOk()->assertSee('href="/schadstoffe/uran"', false)->assertSee('50 mg/l')->assertSee('1,3 mg/l (WHO)')->assertSee('Welcher Filter entfernt was?');
        $this->get('/en/schadstoffe')->assertOk()->assertSee('href="/en/schadstoffe/uran"', false)->assertSee('Which filter removes what?');
        $this->get('/sitemap.xml')->assertSee('/schadstoffe/uran</loc>', false)->assertSee('/en/schadstoffe</loc>', false);
        $this->assertSame(['blei'], Contaminants::search('Blei im Wasser'));
        $this->assertSame(['pestizide'], Contaminants::search('Glyphosat'));
        $this->assertSame([], Contaminants::search('und ab'));
        $this->get('/suche?q=nitrat')->assertOk()->assertSee('href="/schadstoffe/nitrat"', false);
        $p = $this->product('linked', 'under-sink-ro');
        $this->get('/products/'.$p->slug)->assertOk()->assertSee('href="/schadstoffe/blei"', false);
        foreach (['articles/pfas-drinking-water', 'articles/reverse-osmosis', 'knowledge'] as $path) {
            Page::create(['path' => $path, 'type' => 'article', 'locale' => 'de', 'title' => 'T', 'main_html' => '<main><p>Text</p></main>', 'head_html' => '']);
            $this->get('/'.$path)->assertOk()->assertSee('href="/schadstoffe/pfas"', false);
        }
    }
}
