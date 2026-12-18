<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\Review;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SiteTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->artisan('wasser:import-legacy')->assertSuccessful();
    }

    public function test_legacy_pages_render_with_their_seo_head(): void
    {
        $this->get('/')->assertOk()->assertSee('<link rel="canonical" href="https://wasser.market/">', false);
        $this->get('/products/3m-3mro301')->assertOk()
            ->assertSee('<title>3M 3MRO301 – Daten &amp; technische Angaben</title>', false)
            ->assertSee('application/ld+json', false);
        $this->get('/articles/reverse-osmosis-en')->assertOk()->assertSee('<html lang="en">', false);
    }

    public function test_old_urls_redirect_permanently(): void
    {
        $this->get('/products.html')->assertRedirect('/products')->assertStatus(301);
        $this->get('/index.html')->assertRedirect('/')->assertStatus(301);
        $this->get('/reviews')->assertRedirect('/community')->assertStatus(301);
        $this->get('/does-not-exist')->assertNotFound();
    }

    public function test_feeds_and_sitemap(): void
    {
        $this->getJson('/data/products.json')->assertOk()->assertJsonCount(Product::count());
        $this->get('/sitemap.xml')->assertOk()->assertSee('<loc>https://wasser.market/products/3m-3mro301</loc>', false);
    }

    public function test_new_product_without_legacy_page_uses_template_and_review_products_are_hidden(): void
    {
        $p = Product::create(['slug' => 'test-brand-x1', 'brand_name' => 'Test Brand', 'name' => 'X1', 'status' => 'published', 'specs' => ['flow_l_min' => 2]]);
        $this->get('/products/test-brand-x1')->assertOk()->assertSee('Test Brand X1')->assertSee('Durchfluss (l/min)');
        $p->update(['status' => 'review']);
        $this->get('/products/test-brand-x1')->assertNotFound();
    }

    public function test_reviews_are_moderated(): void
    {
        $this->postJson('/api/reviews', ['product_id' => 'pearl', 'name' => 'Anna', 'rating' => 5, 'comment' => 'Sehr gutes Wasser, leise.'])
            ->assertCreated()->assertJson(['status' => 'pending']);
        $this->getJson('/api/reviews?product_id=pearl')->assertJsonMissing(['name' => 'Anna']);
        Review::where('author', 'Anna')->update(['status' => 'approved']);
        $this->getJson('/api/reviews?product_id=pearl')->assertJsonFragment(['name' => 'Anna']);
    }

    public function test_price_alert_double_opt_in_and_drop_notification(): void
    {
        \Illuminate\Support\Facades\Mail::fake();
        $p = Product::create(['slug' => 'alert-x1', 'brand_name' => 'Test Brand', 'name' => 'X1', 'status' => 'published', 'price' => 500]);
        $this->assertSame(1, $p->priceHistory()->count());

        $this->postJson('/preisalarm', ['product' => 'alert-x1', 'email' => 'Kunde@Example.com', 'target_price' => 450])->assertOk()->assertJson(['confirmed' => false]);
        \Illuminate\Support\Facades\Mail::assertSent(\App\Mail\PriceAlertConfirm::class);
        $alert = \App\Models\PriceAlert::firstOrFail();
        $this->get('/preisalarm/bestaetigen/'.$alert->token)->assertOk();
        $this->assertNotNull($alert->fresh()->confirmed_at);

        $p->update(['price' => 440]);
        $this->assertSame(2, $p->priceHistory()->count());
        $this->artisan('wasser:check-price-alerts')->assertSuccessful();
        \Illuminate\Support\Facades\Mail::assertSent(\App\Mail\PriceDropped::class);
        $this->get('/products/alert-x1')->assertOk()->assertSee('price-chart', false);
    }
}
