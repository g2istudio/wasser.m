<?php

namespace Tests\Feature;

use App\Models\Brand;
use App\Models\Product;
use App\Support\BrandLogo;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BrandLogoTest extends TestCase
{
    use RefreshDatabase;

    public function test_directory_brand_and_product_pages_use_the_uniform_logos(): void
    {
        $this->artisan('wasser:import-legacy')->assertSuccessful();
        $html = $this->get('/brands')->assertOk()->getContent();
        $this->assertStringContainsString('src="/assets/brands/logos/kinetico.webp"', $html);
        $this->assertStringNotContainsString('src="/assets/brands/kinetico.png"', $html);
        $this->assertStringNotContainsString('misterwater-logo-surface', $html);
        // every directory card has a new logo or, without one, the readable brand name
        preg_match_all('#<div class="brand-logo-wrap[^"]*">(.*?)</div>#s', $html, $m);
        $this->assertGreaterThan(80, count($m[1]));
        foreach ($m[1] as $logo) {
            $this->assertMatchesRegularExpression('#src="/assets/brands/(logos/[a-z0-9-]+\.webp|blanco\.svg)"|class="brand-logo-text">[^<]+<#', $logo);
        }

        $this->get('/brands/osmofresh')->assertOk()->assertSee('/assets/brands/logos/osmofresh.webp', false);
        $product = Product::published()->whereHas('brand', fn ($q) => $q->where('slug', 'osmofresh'))->firstOrFail();
        $this->get('/products/'.$product->slug)->assertOk()->assertDontSee('assets/brands/osmofresh.png', false);
    }

    public function test_new_brands_uploads_and_brands_without_a_logo(): void
    {
        $brand = Brand::create(['slug' => 'hydropure', 'name' => 'Hydropure']);
        $this->assertSame('/assets/brands/logos/hydropure.webp', BrandLogo::url($brand));

        $brand->update(['logo' => 'storage/media/brands/hydropure-ab12cd.webp', 'portal_edited_at' => now()]);
        $this->assertStringEndsWith('hydropure-ab12cd.webp', BrandLogo::url($brand));

        // product pages built from the database link to the brand with its logo
        Product::create(['slug' => 'hydropure-one', 'name' => 'One', 'brand_name' => 'Hydropure', 'brand_id' => $brand->id, 'status' => Product::STATUS_PUBLISHED]);
        $this->get('/products/hydropure-one')->assertOk()->assertSee('<a href="/brands/hydropure"><img src=', false);

        $stored = '<div class="device-info"><h1>One</h1></div>';
        $this->assertStringContainsString('hydropure-ab12cd.webp', BrandLogo::productPage($stored, $brand));

        // a tiny stored icon is not used
        $none = Brand::create(['slug' => 'no-logo', 'name' => 'No <Logo>', 'logo' => 'assets/brands/lourdes.png']);
        $this->assertNull(BrandLogo::url($none));
        $this->assertSame('<span class="brand-logo-text">No &lt;Logo&gt;</span>', BrandLogo::html($none));
    }
}
