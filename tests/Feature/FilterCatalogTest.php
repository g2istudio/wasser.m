<?php

namespace Tests\Feature;

use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;
use App\Models\ReplacementFilter;
use App\Support\FilterCatalog;
use App\Support\Taxonomy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FilterCatalogTest extends TestCase
{
    use RefreshDatabase;

    private function product(string $slug, string $brand = 'Acme', array $data = []): Product
    {
        Taxonomy::ensureCategories();
        $b = Brand::firstOrCreate(['slug' => strtolower($brand)], ['name' => $brand]);

        return Product::create($data + ['slug' => $slug, 'brand_id' => $b->id, 'brand_name' => $brand, 'name' => ucfirst($slug), 'status' => 'published',
            'price' => 500, 'currency' => 'EUR', 'category_id' => Category::where('slug', 'under-sink-ro')->value('id')]);
    }

    private function filter(Product $p, array $data): ReplacementFilter
    {
        return ReplacementFilter::create($data + ['product_id' => $p->id, 'name' => 'Sedimentfilter 5 µm', 'model_number' => 'SED-1000', 'filter_type' => 'Sedimentfilter',
            'price' => 12.5, 'currency' => 'EUR', 'lifetime_months' => 6, 'source_url' => 'https://shop.test/sed', 'kind' => 'filter', 'visible' => true, 'counts' => true, 'pack_size' => 1]);
    }

    public function test_one_cartridge_of_several_devices_is_one_page_with_all_devices_and_shops(): void
    {
        $this->filter($this->product('alpha'), []);
        $this->filter($this->product('beta'), ['model_number' => 'SED 1000', 'name' => 'Sedimentfilter 5 µm, Stufe 1', 'price' => 10, 'lifetime_months' => 12, 'source_url' => 'https://www.other.test/x']);
        $this->filter($this->product('hidden', data: ['status' => 'review']), ['model_number' => 'SED-1000']);

        $this->assertCount(1, FilterCatalog::items());
        $this->get('/ersatzfilter/acme-sed-1000')->assertOk()->assertSee('<h1>Sedimentfilter 5 µm</h1>', false)
            ->assertSee('Passt in 2 Geräte')->assertSee('Acme Alpha')->assertSee('Acme Beta')->assertDontSee('Acme Hidden')
            ->assertSee('6–12 Monate')->assertSeeInOrder(['other.test', '10,00 €', 'shop.test', '12,50 €'])
            ->assertSee('content="index,follow', false);
        $this->get('/en/ersatzfilter/acme-sed-1000')->assertOk()->assertSee('Fits 2 devices')->assertSee('€12.50')
            ->assertSee('<link rel="canonical" href="https://wasser.market/en/ersatzfilter/acme-sed-1000">', false)->assertDontSee('Geräte');
    }

    public function test_short_numbers_of_different_brands_stay_apart_and_old_addresses_redirect(): void
    {
        $this->filter($this->product('alpha'), ['model_number' => 'CF', 'name' => 'Kohle']);
        $this->filter($this->product('gamma', 'Other'), ['model_number' => 'CF', 'name' => 'Starterpaket']);
        $this->filter($this->product('beta'), ['model_number' => 'PD-2010', 'name' => 'Mineral']);
        $this->filter($this->product('delta', 'Other'), ['model_number' => 'PD-2010', 'name' => 'Mineral']);

        $this->assertEqualsCanonicalizing(['acme-cf', 'other-cf', 'acme-pd-2010'], FilterCatalog::items()->keys()->all());
        $this->get('/ersatzfilter/other-pd-2010')->assertRedirect('/ersatzfilter/acme-pd-2010')->assertStatus(301);
        $this->get('/ersatzfilter/unknown')->assertNotFound();
    }

    public function test_device_and_article_number_lead_to_the_filter(): void
    {
        $p = $this->product('alpha');
        $this->filter($p, []);
        $this->filter($p, ['name' => 'Wasserhahn', 'model_number' => 'T-77', 'filter_type' => 'Wasserhahn', 'kind' => 'part', 'price' => null]);
        $this->product('empty');

        $this->getJson('/data/filter-devices.json')->assertExactJson(['acme' => [['alpha', 'Alpha']]]);
        $this->get('/ersatzfilter')->assertOk()->assertSee('content="index,follow', false)->assertSee('/ersatzfilter/typ/sedimentfilter', false);
        $this->get('/ersatzfilter?geraet=alpha')->assertOk()->assertSee('Filter für Acme Alpha')->assertSee('Wasserhahn')->assertSee('noindex,follow');
        $this->get('/ersatzfilter?geraet=empty')->assertRedirect('/products/empty');
        $this->get('/ersatzfilter?geraet=nope')->assertRedirect('/ersatzfilter');
        $this->get('/ersatzfilter?marke=acme')->assertRedirect('/ersatzfilter/marke/acme');
        foreach (['sed1000', 'SED-1000', 'acme sed-1000', 'sed-10'] as $q) {
            $this->assertSame('acme-sed-1000', FilterCatalog::search($q)['items'][0]['slug'] ?? null, $q);
        }
        $this->get('/suche?q=SED-1000')->assertOk()->assertSee('/ersatzfilter/acme-sed-1000', false);
        $this->get('/ersatzfilter?q=zzz999')->assertOk()->assertSee('haben wir noch nicht');
        $this->get('/ersatzfilter?q[]=a&geraet[]=b')->assertOk();
        $this->get('/ersatzfilter?q='.urlencode('<script>alert(1)</script>'))->assertOk()->assertDontSee('<script>alert(1)', false);
    }

    public function test_lists_sitemap_and_links_on_the_product_page(): void
    {
        $p = $this->product('alpha');
        $row = $this->filter($p, []);
        $this->filter($p, ['name' => 'Dichtung', 'model_number' => 'O-55555', 'filter_type' => 'Dichtung', 'kind' => 'part']);
        $this->get('/ersatzfilter/typ/sedimentfilter')->assertOk()->assertSee('/ersatzfilter/acme-sed-1000', false)->assertDontSee('O-55555');
        $this->get('/ersatzfilter/typ/sedimentfilter?marke=acme')->assertOk()->assertSee('noindex,follow');
        $this->get('/ersatzfilter/typ/sedimentfilter?seite=9')->assertNotFound();
        $this->get('/ersatzfilter/typ/pumpen')->assertNotFound();
        $this->get('/ersatzfilter/marke/acme')->assertOk()->assertSee('1 Filter und 1 Ersatzteil für 1 Gerät von Acme');
        $this->get('/products/alpha')->assertOk()->assertSee('href="/ersatzfilter/acme-sed-1000"', false)->assertSee('/ersatzfilter/marke/acme', false);
        $this->get('/sitemap.xml')->assertOk()->assertSee('https://wasser.market/ersatzfilter/acme-sed-1000</loc>', false)
            ->assertSee('/ersatzfilter/typ/sedimentfilter</loc>', false)->assertDontSee('acme-o-55555');

        // the catalogue follows a change of the rows
        $row->update(['visible' => false]);
        $this->get('/ersatzfilter/acme-sed-1000')->assertNotFound();
    }

    public function test_every_type_of_the_catalogue_exists_and_has_texts(): void
    {
        foreach (FilterCatalog::TYPES as $key => $type) {
            $this->assertArrayHasKey($type[0], ReplacementFilter::TYPES, $key);
            $this->assertCount(5, array_filter($type), $key);
        }
    }
}
