<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Support\CatalogFilters;
use App\Support\CatalogGrid;
use App\Support\Removal;
use App\Support\Taxonomy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CatalogFiltersTest extends TestCase
{
    use RefreshDatabase;

    private function product(string $category, array $attributes = []): Product
    {
        Taxonomy::ensureCategories();
        static $n = 0;

        return Product::create($attributes + ['slug' => 'geraet-'.++$n, 'name' => 'Gerät '.$n, 'brand_name' => 'Marke', 'status' => 'published',
            'category_id' => Category::where('slug', $category)->value('id')])->load('category', 'replacementFilters');
    }

    public function test_a_device_matches_by_statement_or_technology_only(): void
    {
        $ro = $this->product('under-sink-ro');
        $this->assertSame(['limescale', 'pollutants'], CatalogFilters::keys($ro));

        $stated = $this->product('drinking-water-filters', ['care' => ['removes' => ['viruses' => '99,9 %'], 'removes_named' => ['bacteria', 'sediment']],
            'specs' => ['Kindersicherung' => 'ja', 'Remineralisierung' => 'Magnesium']]);
        $this->assertEqualsCanonicalizing(['bacteria', 'viruses', 'rust', 'childlock', 'minerals'], CatalogFilters::keys($stated));

        $silent = $this->product('drinking-water-filters', ['specs' => ['Kindersicherung' => 'nein', 'Remineralisierung' => 'Nein / nicht Bestandteil', 'Technologie' => 'Kalkschutzfilter']]);
        $this->assertSame([], CatalogFilters::keys($silent));
        $this->assertSame([], CatalogFilters::keys($this->product('components', ['name' => 'Umkehrosmose-Membran'])));
    }

    public function test_bacteria_need_a_statement_or_a_built_in_barrier(): void
    {
        $matches = fn (Product $p) => in_array('bacteria', CatalogFilters::keys($p), true);
        $filter = fn (array $attributes) => $this->product('drinking-water-filters', $attributes);

        $this->assertTrue($matches($filter(['specs' => ['Technologie' => 'Ultrafiltration (Hohlfaser)']])));
        $this->assertTrue($matches($filter(['category_label' => 'UV Disinfection'])));
        $this->assertFalse($matches($filter(['specs' => ['Technologie' => 'Aktivkohle', 'Filter' => 'Ultrafiltration optional erhältlich']])));
        $this->assertFalse($matches($filter(['specs' => ['Hygiene' => 'UV-Desinfektion im Tank', 'UV-Schutz' => 'Schauglas']])));

        $spare = $filter([]);
        $spare->replacementFilters()->create(['name' => 'UF-Membran', 'filter_type' => 'Ultrafiltration']);
        $this->assertFalse($matches($spare->load('replacementFilters')));
    }

    public function test_hand_checked_statements_correct_the_card(): void
    {
        $checks = json_decode(file_get_contents(database_path('data/removal-checks.json')), true);
        $this->assertNotEmpty($checks);
        foreach ($checks as $slug => $substances) {
            $this->assertSame([], array_diff(array_keys($substances), [...array_keys(Removal::SUBSTANCES), 'minerals', 'scale']), $slug);
        }

        $care = ['care' => ['removes_named' => ['bacteria']]];
        $refuted = array_key_first(array_filter($checks, fn ($c) => ($c['bacteria'] ?? null) === false));
        $this->assertNotContains('bacteria', Removal::reduced($this->product('drinking-water-filters', ['slug' => $refuted] + $care)));
        $stated = array_key_first(array_filter($checks, fn ($c) => ($c['bacteria'] ?? null) === true));
        $this->assertContains('bacteria', Removal::reduced($this->product('drinking-water-filters', ['slug' => $stated])));

        Product::where('slug', $refuted)->first()->update(['care' => ['removes' => ['bacteria' => '99,9 %']]]);
        $this->assertContains('bacteria', Removal::reduced(Product::where('slug', $refuted)->first()));
    }

    public function test_optional_parts_and_other_cartridges_do_not_count(): void
    {
        $keys = fn (string $category, array $attributes) => CatalogFilters::keys($this->product($category, $attributes));

        foreach (['Sprudelsystem, keine Umkehrosmose', 'Umkehrosmose optional erhältlich', 'Umkehrosmose-kompatibel: Ja'] as $text) {
            $this->assertSame([], $keys('water-dispensers', ['specs' => ['Technologie' => $text]]), $text);
        }
        $this->assertSame(['limescale', 'pollutants'], $keys('water-dispensers', ['specs' => ['Technologie' => 'Umkehrosmose, Kühlung']]));
        $this->assertSame(['limescale'], $keys('commercial', ['category_label' => 'Water Softener', 'specs' => ['Vorbehandlung' => 'vor Umkehrosmose']]));
        $this->assertSame(['limescale', 'pollutants'], $keys('under-sink-ro', ['specs' => ['Mineralisierungsregler' => 'Regler am Gerät', 'Filter' => 'Aktivkohle nach Wahl']]));
        $this->assertSame(['minerals'], $keys('drinking-water-filters', ['specs' => ['Technologie' => 'Keramik und Mineralisierungsstufe']]));

        $filter = $this->product('drinking-water-filters');
        $filter->replacementFilters()->createMany([['name' => 'Mineralisierung (Zubehör)', 'filter_type' => 'Mineralisierung'], ['name' => 'Aktivkohle (nach Wahl)', 'filter_type' => 'Aktivkohle']]);
        $this->assertSame([], CatalogFilters::keys($filter->load('replacementFilters')));
    }

    public function test_scale_protection_is_no_softening(): void
    {
        $p = $this->product('drinking-water-filters', ['slug' => 'carbonit-duschfilter-kalk', 'care' => ['removes_named' => ['hardness']]]);
        $this->assertSame(['limescale'], CatalogFilters::keys($p));
        $this->assertNotContains('hardness', Removal::reduced($p));
    }

    public function test_the_category_correction_moves_devices_and_adjusts_contradictory_labels(): void
    {
        $file = database_path('migrations/2026_12_26_000001_correct_product_categories.php');
        $migration = require $file;
        $moves = (new \ReflectionClassConstant($migration, 'MOVES'))->getValue();
        $slugs = array_merge(...array_values($moves));
        $this->assertSame($slugs, array_values(array_unique($slugs)));
        $this->product('drinking-water-filters', ['slug' => $moves['whole-house'][0]]);
        $migration->up();
        $this->assertSame('whole-house', Product::where('slug', $moves['whole-house'][0])->first()->category->slug);
    }

    public function test_stage_numbers_are_read_from_the_usual_spellings(): void
    {
        foreach (['5' => [5], '4 (Sediment PP 5 µm, 2in1-Filter)' => [4], '5–7' => [5, 6, 7], 'MONO: 1; DUO: 2; TRIO: 3' => [1, 2, 3],
            '2 Vorfilter + 2 RO-Membranen' => [], '—' => []] as $text => $expected) {
            $this->assertSame($expected, CatalogFilters::stages($this->product('under-sink-ro', ['specs' => ['Filterstufen' => (string) $text]])), (string) $text);
        }
        $this->assertSame([6], CatalogFilters::stages($this->product('under-sink-ro', ['summary' => 'Eine 6-stufige Anlage.'])));
    }

    public function test_page_and_catalogue_file_carry_the_filters(): void
    {
        $this->artisan('wasser:import-legacy')->assertSuccessful();
        $p = $this->product('under-sink-ro', ['specs' => ['Filterstufen' => '5']]);
        $this->get('/products')->assertOk()->assertSee('id="catalogFilters"', false)->assertSee('Entfernt Bakterien')->assertSee('6 und mehr');
        $this->get('/en/products')->assertOk()->assertSee('Removes bacteria')->assertDontSee('>Entfernt Bakterien<', false);
        $js = $this->get('/data/catalog.js')->assertOk()->getContent();
        $cards = collect(json_decode(substr($js, strpos($js, '=') + 1, strrpos($js, ']') - strpos($js, '=')), true))->keyBy('id');
        $this->assertSame(['limescale', 'pollutants'], $cards[$p->slug]['filters']);
        $this->assertSame([5], $cards[$p->slug]['stage_counts']);
    }

    public function test_the_grid_is_kept_until_a_product_changes(): void
    {
        $html = '<div class="product-grid" id="productCatalogGrid"><div class="product-card" data-product-id="gone"><div><div><button></button></div></div></div>';
        $p = Product::create(['slug' => 'grid-a', 'brand_name' => 'Acme', 'name' => 'Grid A', 'status' => 'published']);
        $first = CatalogGrid::cached($html);
        \Illuminate\Support\Facades\DB::enableQueryLog();
        $this->assertSame($first, CatalogGrid::cached($html));
        $this->assertStringNotContainsString('from "products" where', json_encode(\Illuminate\Support\Facades\DB::getQueryLog()));
        $p->update(['status' => 'draft']);
        $this->assertNull(\Illuminate\Support\Facades\Cache::get('catalog.grid.de'));
    }
}
