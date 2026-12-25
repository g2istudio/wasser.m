<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Support\CatalogFilters;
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
}
