<?php

namespace Tests\Feature;

use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;
use App\Models\ReplacementFilter;
use App\Support\Taxonomy;
use App\Support\Tco;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ProductCareTest extends TestCase
{
    use RefreshDatabase;

    private function product(string $slug, string $category, array $data = []): Product
    {
        Taxonomy::ensureCategories();
        $brand = Brand::firstOrCreate(['slug' => 'acme'], ['name' => 'Acme']);

        return Product::create($data + ['slug' => $slug, 'brand_id' => $brand->id, 'brand_name' => 'Acme', 'name' => $slug, 'status' => 'published',
            'price' => 500, 'currency' => 'EUR', 'category_id' => Category::where('slug', $category)->value('id')]);
    }

    private function import(array $products, array $options = [], array $brands = []): void
    {
        $file = tempnam(sys_get_temp_dir(), 'care');
        file_put_contents($file, json_encode(['checked' => '2026-12-23', 'brands' => $brands, 'products' => $products]));
        $this->artisan('wasser:import-care', ['--file' => $file] + $options)->assertSuccessful();
        unlink($file);
    }

    public function test_the_data_file_is_complete_and_safe_to_import(): void
    {
        $data = json_decode((string) file_get_contents(database_path('data/product-care.json')), true);
        $slugs = array_column($data['products'], 'slug');
        $this->assertGreaterThan(400, count($slugs));
        $this->assertSame($slugs, array_unique($slugs));
        foreach ($data['products'] as $p) {
            foreach ($p['items'] ?? [] as $i) {
                $this->assertContains($i['kind'], ['filter', 'part'], $p['slug']);
                $this->assertMatchesRegularExpression('#^https?://#', $i['url'], $p['slug']);
                $this->assertTrue(! isset($i['price']) || ($i['price'] > 0 && in_array($i['currency'], \App\Models\Product::CURRENCIES, true)), $p['slug']);
                $this->assertTrue(! isset($i['type']) || isset(ReplacementFilter::TYPES[$i['type']]), $p['slug'].' '.($i['type'] ?? ''));
                $this->assertTrue(! isset($i['months_min']) || $i['months_min'] < $i['months'], $p['slug']);
            }
            foreach (array_keys($p['removes'] ?? []) as $substance) {
                $this->assertArrayHasKey($substance, \App\Support\Removal::SUBSTANCES);
            }
        }
    }

    public function test_import_updates_known_filters_and_can_run_again(): void
    {
        $p = $this->product('acme-ro', 'countertop-ro');
        $old = $p->replacementFilters()->create(['name' => 'PP Cartridge', 'price' => 10, 'currency' => 'EUR', 'origin' => 'agent']);
        $twin = $p->replacementFilters()->create(['name' => 'PP cartridge', 'price' => 10, 'currency' => 'EUR', 'origin' => 'agent']);
        $byHand = $p->replacementFilters()->create(['name' => 'Membran', 'price' => 55, 'currency' => 'EUR', 'origin' => 'manual']);
        $stale = $p->replacementFilters()->create(['name' => 'Altes Menue', 'origin' => 'agent']);
        // filters of the old site carry the origin "manual", too; the file names them
        $legacy = $p->replacementFilters()->create(['name' => 'PP-Cartridge', 'price' => 10, 'currency' => 'EUR', 'origin' => 'manual']);
        $set = $p->replacementFilters()->create(['name' => 'Jahresset', 'price' => 70, 'currency' => 'EUR', 'lifetime_months' => 12, 'origin' => 'manual']);
        $foreign = $p->replacementFilters()->create(['name' => 'Carbon', 'price' => 20, 'currency' => 'EUR', 'origin' => 'agent']);
        $entry = ['slug' => 'acme-ro', 'hide' => ['Altes Menue'], 'uncount' => ['Jahresset'], 'warranty' => '3 Jahre', 'persons' => '1–4', 'removes' => ['pfas' => 'bis zu 99 %'], 'items' => [
            ['kind' => 'filter', 'name' => 'Sedimentfilter PP', 'type' => 'Sedimentfilter', 'months' => 12, 'months_min' => 6, 'counted' => true, 'price' => 12.5, 'currency' => 'EUR', 'url' => 'https://acme.test/pp', 'image' => 'https://acme.test/pp.jpg', 'was' => ['PP Cartridge']],
            ['kind' => 'filter', 'name' => 'Membran', 'months' => 24, 'price' => 60, 'currency' => 'EUR', 'url' => 'https://acme.test/ro'],
            ['kind' => 'filter', 'name' => 'Carbon', 'price' => 25, 'currency' => 'USD', 'url' => 'https://acme.test/c'],
            ['kind' => 'part', 'name' => 'Wasserhahn', 'type' => 'Wasserhahn', 'price' => 30, 'currency' => 'EUR', 'url' => 'https://acme.test/tap'],
        ]];
        $this->import([$entry], ['--dry-run' => true]);
        $this->assertSame(7, $p->careItems()->count());
        $this->assertNull($p->fresh()->care);

        $this->import([$entry, ['slug' => 'gone']], [], ['Acme' => ['url' => 'https://acme.test/kontakt', 'phone' => '+49 30 123456']]);
        $this->assertSame(['Sedimentfilter PP', 12.5, 6.0, 'curated'], [$old->fresh()->name, $old->fresh()->price, $old->fresh()->lifetime_min_months, $old->fresh()->origin]);
        // entered by hand: only empty fields are filled
        $this->assertSame([55.0, 24.0, 'manual'], [$byHand->fresh()->price, $byHand->fresh()->lifetime_months, $byHand->fresh()->origin]);
        $this->assertSame([20.0, 'EUR'], [$foreign->fresh()->price, $foreign->fresh()->currency]);
        $this->assertSame([false, false, false], [$stale->fresh()->visible, $twin->fresh()->visible, $legacy->fresh()->visible]);
        $this->assertSame([true, false], [$set->fresh()->visible, $set->fresh()->counts]);
        $this->assertSame(['Wasserhahn'], $p->spareParts()->pluck('name')->all());
        $this->assertSame(4, $p->replacementFilters()->count());
        $missing = $p->fresh()->missing_fields;
        $this->assertSame([], array_intersect(['warranty', 'persons', 'spare_parts', 'removal', 'filters'], $missing));
        $this->assertContains('spare_supply', $missing);
        $this->assertContains('filter_details', $missing);

        // a row of the old site that an earlier import already renamed is recognised as the same filter
        $renamed = $p->replacementFilters()->create(['name' => 'Sedimentfilter PP', 'price' => 12.5, 'currency' => 'EUR', 'lifetime_months' => 12, 'origin' => 'manual']);
        $this->import([$entry], ['--refresh' => true]);
        $this->assertSame([true, false], [$old->fresh()->visible, $renamed->fresh()->visible]);

        $before = $p->careItems()->get()->toArray();
        $p->fresh()->update(['care' => ['warranty' => '5 Jahre'] + $p->fresh()->care]);
        $this->import([$entry]);
        $this->assertSame($before, $p->careItems()->get()->toArray());
        $this->assertSame('5 Jahre', $p->fresh()->care['warranty']);

        $this->get('/products/acme-ro')->assertOk()->assertSee('Wechsel: alle 6–12 Monate')->assertSee('12,50 €')->assertSee('https://acme.test/pp')
            ->assertSee('Ersatzteile &amp; Zubehör', false)->assertSee('bis zu 99 %')->assertSee('data-en="up to 99 %"', false)->assertSee('1–4 Personen')
            ->assertSee('5 Jahre')->assertSee('+49 30 123456')->assertDontSee('Altes Menue')->assertDontSee('acme.test/pp.jpg');
        // the import agent keeps its hands off curated rows and lists no filter twice
        $sync = new \ReflectionMethod(\App\Services\AgentProductImporter::class, 'syncFilters');
        $sync->invoke(app(\App\Services\AgentProductImporter::class), $p->fresh(), ['replacement_filters' => [['name' => 'Sedimentfilter PP', 'price' => 11], ['name' => 'Neuer Filter', 'price' => 9]]]);
        $this->assertSame(12.5, $old->fresh()->price);
        $this->assertSame(['Neuer Filter'], $p->careItems()->where('origin', 'agent')->where('visible', true)->pluck('name')->all());
    }

    public function test_a_product_with_its_own_check_date_updates_rows_read_that_day(): void
    {
        $p = $this->product('acme-new', 'countertop-ro');
        $sameDay = $p->replacementFilters()->create(['name' => 'PCB', 'lifetime_months' => 6, 'origin' => 'agent', 'checked_at' => '2026-12-24']);
        $later = $p->replacementFilters()->create(['name' => 'RO', 'price' => 80, 'currency' => 'EUR', 'origin' => 'agent', 'checked_at' => '2026-12-28']);
        $entry = ['slug' => 'acme-new', 'checked' => '2026-12-24', 'items' => [
            ['kind' => 'filter', 'name' => 'PCB-Filter', 'months' => 12, 'price' => 58, 'currency' => 'EUR', 'url' => 'https://acme.test/pcb', 'was' => ['PCB']],
            ['kind' => 'filter', 'name' => 'RO', 'price' => 99, 'currency' => 'EUR', 'url' => 'https://acme.test/ro'],
        ]];
        $this->import([$entry]);
        $this->assertSame(['PCB-Filter', 12.0, 58.0, 'curated'], [$sameDay->fresh()->name, $sameDay->fresh()->lifetime_months, $sameDay->fresh()->price, $sameDay->fresh()->origin]);
        $this->assertSame(80.0, $later->fresh()->price);

        // once taken over, a price changed on that day stays
        $sameDay->fresh()->update(['price' => 61]);
        $this->import([$entry]);
        $this->assertSame(61.0, $sameDay->fresh()->price);
    }

    public function test_filters_kept_by_the_brand_are_left_alone(): void
    {
        $p = $this->product('acme-own', 'countertop-ro', ['brand_fields' => ['filters']]);
        $this->import([['slug' => 'acme-own', 'items' => [['kind' => 'filter', 'name' => 'X', 'url' => 'https://acme.test/x']]]]);
        $this->assertSame(0, $p->careItems()->count());
    }

    public function test_yearly_cost_counts_packs_ranges_and_salt(): void
    {
        $p = $this->product('acme-df', 'direct-flow-ro');
        $p->replacementFilters()->create(['name' => 'A', 'price' => 60, 'currency' => 'EUR', 'lifetime_months' => 2, 'pack_size' => 6]);
        $p->replacementFilters()->create(['name' => 'B', 'price' => 99, 'currency' => 'EUR', 'lifetime_months' => 6, 'counts' => false]);
        $p->replacementFilters()->create(['name' => 'C', 'price' => 40, 'currency' => 'USD', 'lifetime_months' => 12]);
        $tco = Tco::for($p->fresh());
        $this->assertSame(60.0, $tco['filters_per_year']);
        $this->assertSame(['C', 'RO-Membran'], $tco['open']);
        $this->get('/products/acme-df')->assertOk()->assertSee('mind. ')->assertSee('Alternative oder Zubehör');

        $big = $this->product('acme-big', 'under-sink-ro');
        $big->replacementFilters()->create(['name' => 'Kleiner Filterwechsel', 'price' => 97, 'currency' => 'EUR', 'lifetime_months' => 12]);
        $big->replacementFilters()->create(['name' => 'Großer Filterwechsel', 'price' => 247, 'currency' => 'EUR', 'lifetime_months' => 24]);
        $year = Tco::running($big->fresh());
        // year 1: 97 €, year 2: 247 €; no membrane named, so it is a minimum
        $this->assertSame([172.0, ['RO-Membran']], [$year['filters'], $year['open']]);

        $s = $this->product('acme-soft', 'water-softeners', ['specs' => ['Salzverbrauch pro Regeneration' => '4 kg', 'Harzmenge' => '25 L', 'Wasserverbrauch pro Regeneration' => '150 L']]);
        $year = Tco::running($s->fresh());
        // 3 × 125 l × 365 days × 17.85 °f = 2443 °f·m³ / 125 per regeneration = 19.5 regenerations
        $this->assertEqualsWithDelta(78.2, $year['salt_kg'], 0.2);
        $this->assertEqualsWithDelta(13.2, $year['water'], 0.1);
        $this->assertNull(Tco::for($s->fresh())['per_liter_label']);
        $this->get('/products/acme-soft')->assertOk()->assertSee('kg Salz pro Jahr')->assertSee('nötig für die Regeneration');
        $this->assertNull(Tco::running($this->product('acme-soft2', 'water-softeners', ['specs' => ['Salzverbrauch' => '0,7–3,8 kg pro Regeneration', 'Harzmenge' => '25 L']])->fresh()));
    }

    public function test_filter_photos_are_stored_on_our_server(): void
    {
        Storage::fake('public');
        ob_start();
        imagepng(imagecreatetruecolor(8, 8));
        $png = ob_get_clean();
        Http::fake(['acme.test/ok.png' => Http::response($png), '*' => Http::response('', 403)]);
        $p = $this->product('acme-photo', 'countertop-ro');
        $a = $p->replacementFilters()->create(['name' => 'A', 'image' => 'https://acme.test/ok.png']);
        $b = $p->replacementFilters()->create(['name' => 'B', 'image' => 'https://acme.test/ok.png']);
        $c = $p->replacementFilters()->create(['name' => 'C', 'image' => 'https://acme.test/no.png']);
        $this->artisan('wasser:localize-images', ['--only' => 'filters'])->assertSuccessful();
        $path = 'media/filters/'.md5('https://acme.test/ok.png').'.webp';
        Storage::disk('public')->assertExists($path);
        $this->assertSame('storage/'.$path, $a->fresh()->image);
        $this->assertSame('https://acme.test/ok.png', $b->fresh()->image_source);
        $this->assertNull($c->fresh()->imageUrl());
        Http::assertSentCount(2);
    }

    public function test_admin_can_open_the_product_with_filters_and_parts(): void
    {
        $p = $this->product('acme-admin', 'countertop-ro', ['care' => ['removes_named' => ['pfas'], 'persons' => '2']]);
        $p->careItems()->create(['name' => 'Pumpe 24V', 'kind' => 'part']);
        $this->actingAs(\App\Models\User::factory()->create(['is_admin' => true]));
        \Filament\Facades\Filament::setCurrentPanel(\Filament\Facades\Filament::getPanel('admin'));
        \Livewire\Livewire::test(\App\Filament\Resources\Products\Pages\EditProduct::class, ['record' => $p->getRouteKey()])
            ->fillForm(['care.warranty' => '2 Jahre', 'care.persons' => null, 'care.removes.lead' => '98 %'])->call('save')->assertHasNoFormErrors();
        $this->assertEquals(['removes_named' => ['pfas'], 'warranty' => '2 Jahre', 'removes' => ['lead' => '98 %']], $p->fresh()->care);
        \Livewire\Livewire::test(\App\Filament\Resources\Products\RelationManagers\ReplacementFiltersRelationManager::class,
            ['ownerRecord' => $p, 'pageClass' => \App\Filament\Resources\Products\Pages\EditProduct::class])->assertSuccessful()->assertSee('Pumpe 24V');
    }
}
