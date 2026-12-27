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
        $this->get('/articles/reverse-osmosis-en')->assertRedirect('/en/articles/reverse-osmosis');
        $this->get('/en/articles/reverse-osmosis')->assertOk()->assertSee('<html lang="en">', false)
            ->assertSee('<link rel="canonical" href="https://wasser.market/en/articles/reverse-osmosis">', false)
            ->assertSee('hreflang="de" href="https://wasser.market/articles/reverse-osmosis"', false);
        $this->get('/en/products/3m-3mro301')->assertOk()->assertSee('href="/en/products"', false);
        $this->get('/')->assertSee('<html lang="de">', false)->assertSee('data-page-lang="de"', false);
    }

    public function test_old_urls_redirect_permanently(): void
    {
        $this->get('/products.html')->assertRedirect('/products')->assertStatus(301);
        $this->get('/index.html')->assertRedirect('/')->assertStatus(301);
        $this->get('/reviews')->assertRedirect('/community')->assertStatus(301);
        $this->get('/hydrogen-bottles')->assertRedirect('/kategorien/wasserstoffflaschen')->assertStatus(301);
        $this->get('/community/reviews/blackwater-pearl-beispiel-a')->assertRedirect('/community')->assertStatus(301);
        $this->get('/does-not-exist')->assertNotFound()->assertSee('Diese Seite gibt es nicht')->assertSee('noindex', false);
        $this->get('/en/does-not-exist')->assertNotFound()->assertSee('This page does not exist');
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
        $this->get('/products/test-brand-x1')->assertStatus(302)->assertDontSee('Durchfluss');

        // Admins see unpublished cards as a marked, non-indexed preview.
        $admin = \App\Models\User::factory()->create(['is_admin' => true]);
        $this->actingAs($admin)->get('/products/test-brand-x1')->assertOk()
            ->assertSee('Vorschau für Admins')->assertSee('Test Brand X1')->assertHeader('X-Robots-Tag', 'noindex, nofollow');
        $this->actingAs(\App\Models\User::factory()->create(['is_admin' => false]))->get('/products/test-brand-x1')->assertStatus(302);
    }

    public function test_agent_specs_are_shown_in_german_without_empty_rows(): void
    {
        $brand = \App\Models\Brand::create(['name' => 'Speclabel', 'slug' => 'speclabel']);
        Product::create(['brand_id' => $brand->id, 'brand_name' => 'Speclabel', 'name' => 'Speclabel One', 'slug' => 'speclabel-one',
            'status' => 'published', 'specs' => ['technology' => 'Ion Exchange Water Softening', 'maximum_inlet_pressure' => '6 bar',
                'dimensions_raw' => '-', 'Kaltwasser' => '—', 'Datenhinweis' => 'Interne Notiz', 'frequency_hz' => '50-60 Hz Hz', 'tankless' => true]]);
        $this->get('/products/speclabel-one')->assertOk()
            ->assertSee('Ionenaustausch (Enthärtung)')->assertSee('Max. Eingangsdruck')->assertSee('50-60 Hz')->assertDontSee('Hz Hz</td>', false)
            ->assertDontSee('>Abmessungen</td>', false)->assertDontSee('>Kaltwasser</td>', false)->assertDontSee('Interne Notiz');
        $this->get('/en/products/speclabel-one')->assertOk()->assertSee('Maximum inlet pressure')->assertSee('>Ion Exchange Water Softening</td>', false);
    }

    public function test_cards_list_what_the_manufacturer_has_to_be_asked_for(): void
    {
        \App\Support\Taxonomy::ensureCategories();
        $id = fn (string $slug) => \App\Models\Category::where('slug', $slug)->value('id');
        $p = Product::create(['slug' => 'ask-soft', 'brand_name' => 'Ask', 'name' => 'Soft 10', 'status' => 'published', 'category_id' => $id('water-softeners'),
            'specs' => ['Gewicht' => '12 kg', 'maximum_inlet_pressure' => '6 bar', 'dimensions_raw' => '-', 'installation_type' => 'Hauseingang']]);
        $missing = $p->fresh()->missing_fields;
        foreach (['resin', 'capacity', 'dimensions', 'warranty', 'price', 'photo'] as $field) {
            $this->assertContains($field, $missing);
        }
        foreach (['weight', 'pressure', 'installation', 'drain_ratio', 'noise', 'lab', 'filters'] as $field) {
            $this->assertNotContains($field, $missing);
        }
        // new data shortens the list by itself, and the price history still sees the change
        $p->update(['price' => 900, 'specs' => $p->specs + ['Harzmenge' => '10 l', 'Garantie' => '2 Jahre']]);
        $this->assertSame([], array_intersect(['resin', 'warranty', 'price'], $p->fresh()->missing_fields));
        $this->assertSame(1, $p->priceHistory()->count());
        $this->artisan('wasser:missing-data ask-soft --na=documents --report')->assertSuccessful();
        $this->assertNotContains('documents', $p->fresh()->missing_fields);
        $this->assertNull($p->fresh()->sources_checked_at);
        $this->artisan('wasser:missing-data ask-soft --na=nonsense')->assertFailed();
        // the list is for the editors, not for visitors
        $this->get('/products/ask-soft')->assertOk()->assertDontSee('Beim Hersteller anfragen');
        $admin = \App\Models\User::factory()->create(['is_admin' => true]);
        $this->actingAs($admin)->get('/admin/products')->assertOk()->assertSee('Beim Hersteller anfragen');
        $this->actingAs($admin)->get("/admin/products/{$p->id}/edit")->assertOk()->assertSee('Harz', false)->assertSee('Trifft auf dieses Gerät nicht zu');
    }

    public function test_migrated_page_gives_way_to_newer_data(): void
    {
        $p = Product::create(['slug' => 'old-osmo', 'brand_name' => 'Old', 'name' => 'Osmo', 'status' => 'published', 'summary' => 'Alter Text.', 'source_url' => 'products/old-osmo',
            'specs' => ['Durchfluss' => '2 l/min', 'technology' => 'Reverse Osmosis', 'Gewicht' => '—'],
            'extra' => ['compare_card' => ['id' => 'old-osmo', 'brand' => 'Old', 'name' => 'Osmo', 'cat' => 'Countertop', 'membrane' => 'RO 800 GPD', 'dimensions' => 'Not published', 'flow' => 'bis 99 %', 'warranty' => '3 Jahre']]]);
        $p->page()->create(['path' => 'products/old-osmo', 'type' => 'product', 'title' => 'Old Osmo', 'in_sitemap' => true,
            'main_html' => '<main><p>Fester alter Aufbau. Alter Text.</p><table><tr><td>2 l/min</td><td>Reverse Osmosis</td></tr></table>'
                .'<section class="product-seo-guide" aria-labelledby="g"><h2>Einsatz und Auswahl</h2></section></main>']);
        $this->get('/products/old-osmo')->assertOk()->assertSee('Fester alter Aufbau');

        $html = '<main><p>Alter Text. 2 l/min Reverse Osmosis</p><a class="btn primary" href="https://old.example/x?a=1&amp;b=2" target="_blank">Offizielle Produktseite ↗</a></main>';
        $this->assertTrue($p->outgrewPage($html)); // the address was corrected or removed
        $this->assertFalse($p->fill(['source_url' => 'https://old.example/x?a=1&b=2'])->outgrewPage($html));
        $p->refresh();

        $p->update(['specs' => ['Durchfluss' => '2 l/min', 'technology' => 'Ion Exchange Water Softening', 'weight_kg' => '350 g',
            'Leistung' => '87 W', 'Herkunft' => 'Korea', 'Breite' => '220 mm', 'Tiefe' => '510 mm', 'Höhe' => '437 mm', 'Garantie' => '5 Jahre']]);
        $this->get('/products/old-osmo')->assertOk()->assertDontSee('Fester alter Aufbau')->assertSee('Ionenaustausch (Enthärtung)')
            ->assertSee('350 g')->assertDontSee('Offizielle Produktseite')->assertDontSee('Gewicht (kg)')->assertSee('Einsatz und Auswahl');
        // the comparison: gaps filled, the corrected technology shown, a curated value kept
        $card = $p->fresh()->compareCard();
        $this->assertSame(['220 mm × 510 mm × 437 mm', 'Ionenaustausch (Enthärtung)', '3 Jahre', '2 l/min', '87 W', 'Korea', '—'], [$card['dimensions'], $card['membrane'], $card['warranty'], $card['flow'], $card['power'], $card['country'], $card['noise']]);
        $this->assertSame($card['dimensions'], collect($this->get('/data/products.json')->json())->firstWhere('slug', 'old-osmo')['compare_card']['dimensions']);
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

    public function test_review_photos_helpful_votes_and_brand_reply(): void
    {
        \Illuminate\Support\Facades\Storage::fake('public');
        $p = Product::create(['slug' => 'rev-x1', 'brand_name' => 'Test Brand', 'name' => 'X1', 'status' => 'published']);
        $this->post('/api/reviews', [
            'product_id' => 'rev-x1', 'name' => 'Ina', 'rating' => 4, 'comment' => 'Funktioniert seit Monaten gut.',
            'purchase_note' => 'Amazon 123', 'photos' => [\Illuminate\Http\UploadedFile::fake()->image('a.jpg')],
        ], ['Accept' => 'application/json'])->assertCreated();
        $review = Review::latest('id')->firstOrFail();
        $this->assertCount(1, $review->photos);
        \Illuminate\Support\Facades\Storage::disk('public')->assertExists($review->photos[0]);

        $this->postJson('/api/reviews/'.$review->id.'/helpful')->assertNotFound(); // not approved yet
        $review->update(['status' => 'approved', 'verified' => true, 'brand_reply' => 'Danke!', 'brand_reply_at' => now()]);
        $this->postJson('/api/reviews/'.$review->id.'/helpful')->assertOk()->assertJson(['helpful' => 1, 'counted' => true]);
        $this->postJson('/api/reviews/'.$review->id.'/helpful')->assertOk()->assertJson(['helpful' => 1, 'counted' => false]);

        $this->getJson('/api/reviews?product_id=rev-x1')->assertOk()
            ->assertJsonPath('data.0.verified', true)
            ->assertJsonPath('data.0.reply.text', 'Danke!')
            ->assertJsonPath('data.0.reply.author', 'Test Brand')
            ->assertJsonPath('data.0.photos.0', '/storage/'.$review->photos[0]);
    }

    public function test_external_reviews_wait_for_approval_and_their_photos_for_permission(): void
    {
        \Illuminate\Support\Facades\Storage::fake('public');
        \Illuminate\Support\Facades\Storage::fake('local');
        $photo = \Illuminate\Http\UploadedFile::fake()->image('a.jpg', 40, 30);
        \Illuminate\Support\Facades\Http::fake(['shop.test/*' => \Illuminate\Support\Facades\Http::response(file_get_contents($photo->getPathname()))]);
        Product::create(['slug' => 'ext-x1', 'brand_name' => 'Test Brand', 'name' => 'X1', 'status' => 'published']);
        $entry = ['key' => 'ext-1', 'product' => 'ext-x1', 'rating' => null, 'date' => '2024-05-01', 'author' => 'Real Name', 'source' => 'Shop',
            'url' => 'https://shop.test/r', 'photos' => ['https://shop.test/p.jpg'], 'de' => 'Nach einem Monat undicht.', 'en' => 'Leaked after a month.'];
        file_put_contents($file = tempnam(sys_get_temp_dir(), 'rev'), json_encode([$entry, ['key' => 'ext-2', 'product' => 'unknown'] + $entry]));

        $this->artisan('wasser:import-reviews', ['--file' => $file, '--dry-run' => true])->expectsOutput('new: 1')->assertSuccessful();
        $this->assertSame(0, Review::where('legacy_id', 'ext-1')->count());
        $this->artisan('wasser:import-reviews', ['--file' => $file])->expectsOutput('not in the catalogue: 1')->expectsOutput('photos loaded: 1')->assertSuccessful();
        $review = Review::firstWhere('legacy_id', 'ext-1');
        $this->assertSame('pending', $review->status);
        $this->getJson('/api/reviews?product_id=ext-x1')->assertJsonCount(0, 'data');

        // the photo opens for an admin only
        $photoUrl = $review->sourcePhotoUrls()[0];
        $this->get($photoUrl)->assertRedirect();
        $admin = \App\Models\User::factory()->create();
        $admin->forceFill(['is_admin' => true])->save();
        $this->actingAs($admin)->get($photoUrl)->assertOk()->assertHeader('Content-Type', 'image/webp');
        $this->get('/admin/reviews')->assertOk()->assertSee('Original: Real Name')->assertSee($photoUrl);
        $this->get("/admin/reviews/{$review->id}/edit")->assertOk()->assertSee('Erlaubnis für die Fotos liegt vor')->assertSee($photoUrl);

        // approved: the text without the photo and without the author's name, on /community with the note about its origin
        $review->update(['status' => 'approved']);
        $this->getJson('/api/reviews?product_id=ext-x1')->assertJsonPath('data.0.source.photo_credit', null)->assertJsonPath('data.0.rating', null)
            ->assertJsonPath('data.0.comment_en', 'Leaked after a month.')->assertJsonPath('data.0.photos', [])->assertDontSee('Real Name');
        $this->assertStringNotContainsString('Shop', $this->get('/data/reviews.json')->getContent());
        $this->get('/community')->assertOk()->assertSee('Nach einem Monat undicht.')->assertSee('Woher stammen die Bewertungen?')->assertDontSee('Real Name');

        $review->update(['photo_permission' => true]);
        $public = $this->getJson('/api/reviews?product_id=ext-x1')->json('data.0.photos.0');
        \Illuminate\Support\Facades\Storage::disk('public')->assertExists(substr($public, 9));
        $review->update(['status' => 'rejected']);
        \Illuminate\Support\Facades\Storage::disk('public')->assertMissing(substr($public, 9));

        // the original wording is added to a review that is already there, also after the decision
        file_put_contents($file, json_encode([['title' => 'Schade', 'original' => 'Tropft nach vier Wochen!', 'lang' => 'de', 'rating' => 2] + $entry]));
        $this->artisan('wasser:import-reviews', ['--file' => $file])->expectsOutput('original text added: 1')->assertSuccessful();
        $this->assertSame(['rejected', 2], [$review->fresh()->status, $review->fresh()->rating]);
        $review->refresh()->update(['status' => 'approved']);
        $this->getJson('/api/reviews?product_id=ext-x1')->assertJsonPath('data.0.source.original', 'Tropft nach vier Wochen!')->assertJsonPath('data.0.source.locale', 'de');
        $review->update(['status' => 'rejected']);

        // a full English translation replaces the original for visitors; the original stays in the admin panel
        file_put_contents($file, json_encode([['title_en' => 'Too bad', 'original_en' => 'Drips after four weeks!'] + $entry]));
        $this->artisan('wasser:import-reviews', ['--file' => $file])->expectsOutput('translation added: 1')->assertSuccessful();
        $this->assertSame('rejected', $review->fresh()->status);
        $review->refresh()->update(['status' => 'approved', 'original_locale' => 'ru']);
        $this->getJson('/api/reviews?product_id=ext-x1')->assertJsonPath('data.0.source', ['photo_credit' => null, 'title' => 'Too bad',
            'original' => 'Drips after four weeks!', 'locale' => 'en'])->assertDontSee('Tropft nach vier Wochen!');
        $this->get("/admin/reviews/{$review->id}/edit")->assertOk()->assertSee('Tropft nach vier Wochen!')->assertSee('Drips after four weeks!');
        $review->update(['status' => 'rejected']);

        // a second run leaves the decision and an edited text alone
        $review->update(['body' => 'Geändert']);
        $this->artisan('wasser:import-reviews', ['--file' => $file])->expectsOutput('already there: 1')->assertSuccessful();
        $this->assertSame(['rejected', 'Geändert'], [$review->fresh()->status, $review->fresh()->body]);
        unlink($file);
    }

    public function test_product_rating_comes_from_all_published_reviews_with_stars(): void
    {
        $p = Product::create(['slug' => 'rate-x1', 'brand_name' => 'Test Brand', 'name' => 'X1', 'status' => 'published']);
        $own = $p->reviews()->create(['author' => 'A', 'rating' => 5, 'body' => 'Gut.', 'status' => 'pending']);
        $external = ['author' => 'B', 'body' => 'Undicht.', 'status' => 'approved', 'source_name' => 'Shop', 'source_url' => 'https://shop.test/r'];
        $two = $p->reviews()->create($external + ['rating' => 2]);
        $p->reviews()->create($external + ['rating' => null]);
        $public = $this->getJson('/api/reviews?product_id=rate-x1')->assertJsonCount(2, 'data')->assertJsonPath('rating', ['average' => 2, 'count' => 1, 'external' => 1]);
        // the site a review comes from is only named in the admin panel
        $this->assertNotNull($public->json('data.0.source'));
        $this->assertStringNotContainsString('shop', strtolower($public->getContent()));

        $own->update(['status' => 'approved']);
        $this->getJson('/api/reviews?product_id=rate-x1')->assertJsonPath('rating', ['average' => 3.5, 'count' => 2, 'external' => 1]);
        $this->assertSame([3.5, 2], [$p->fresh()->rating, $p->fresh()->reviews_count]);
        $this->assertStringContainsString('"rating":3.5,"reviews":2', $this->get('/data/catalog.js')->getContent());
        // Google does not allow ratings collected from other sites in the structured data
        $this->get('/products/rate-x1')->assertOk()->assertDontSee('aggregateRating', false);

        $two->delete();
        $this->assertSame([5.0, 1], [$p->fresh()->rating, $p->fresh()->reviews_count]);
        $own->update(['status' => 'rejected']);
        $this->assertSame([null, 0], [$p->fresh()->rating, $p->fresh()->reviews_count]);
    }

    public function test_installer_directory_requests_and_registration(): void
    {
        \Illuminate\Support\Facades\Mail::fake();
        config(['wasser.admin_email' => 'admin@example.com']);
        $this->artisan('wasser:seed-installers')->assertSuccessful();
        $this->get('/professionals?q=60311')->assertOk()->assertSee('Rhein-Main')->assertDontSee('Elbe WasserService');
        $this->get('/professionals/elbe')->assertOk()->assertSee('Musterprofil');

        $this->post('/professionals/anfrage', ['installer' => 'elbe', 'name' => 'Max', 'email' => 'max@example.com', 'plz' => '20095', 'need' => 'Wartung / Filterwechsel', 'consent' => '1'])
            ->assertRedirect();
        $this->assertDatabaseHas('installer_requests', ['email' => 'max@example.com', 'status' => 'new']);
        \Illuminate\Support\Facades\Mail::assertSent(\App\Mail\InstallerRequestMail::class, fn ($m) => $m->hasTo('admin@example.com'));
        \Illuminate\Support\Facades\Mail::assertNotSent(\App\Mail\InstallerRequestMail::class, fn ($m) => $m->hasTo('service@elbe-wasser.example'));

        $this->post('/professionals/eintragen', ['name' => 'Aqua Pro', 'city' => 'Köln', 'plz_prefixes' => '50, 51', 'specialties' => ['Umkehrosmose'], 'email' => 'info@aquapro.example', 'consent' => '1'])
            ->assertRedirect('/professionals/eintragen');
        $new = \App\Models\Installer::where('name', 'Aqua Pro')->firstOrFail();
        $this->assertSame('pending', $new->status);
        $this->assertSame(['50', '51'], $new->plz_prefixes);
        $this->get('/professionals/'.$new->slug)->assertNotFound();

        $new->update(['status' => 'published', 'verified' => true]);
        $this->post('/professionals/anfrage', ['installer' => $new->slug, 'name' => 'Eva', 'email' => 'eva@example.com', 'plz' => '50667', 'consent' => '1'])->assertRedirect();
        \Illuminate\Support\Facades\Mail::assertSent(\App\Mail\InstallerRequestMail::class, fn ($m) => $m->hasTo('info@aquapro.example'));
        $this->assertDatabaseHas('installer_requests', ['email' => 'eva@example.com', 'status' => 'forwarded']);
    }

    public function test_water_quality_by_plz_uses_most_specific_verified_entry(): void
    {
        \App\Models\WaterRegion::create(['plz_prefix' => '10', 'city' => 'Berlin', 'hardness_min_dh' => 14, 'hardness_max_dh' => 20, 'source_url' => 'https://example.com/a', 'verified' => true]);
        \App\Models\WaterRegion::create(['plz_prefix' => '101', 'city' => 'Berlin-Mitte', 'hardness_max_dh' => 18, 'nitrate_mg_l' => 30, 'source_url' => 'https://example.com/b', 'verified' => true]);
        \App\Models\WaterRegion::create(['plz_prefix' => '10115', 'city' => 'Unchecked', 'hardness_max_dh' => 2, 'source_url' => 'https://example.com/c', 'verified' => false]);
        $this->assertSame('Berlin-Mitte', \App\Models\WaterRegion::forPlz('10115')->city);
        $this->get('/wasserqualitaet?plz=10115')->assertOk()->assertSee('Berlin-Mitte')->assertSee('hardness-hart', false)->assertSee('Erhöhter Nitratwert');
        $this->get('/wasserqualitaet?plz=99999')->assertOk()->assertSee('noch keine geprüften Daten');
        $this->get('/wasserqualitaet?dh=5')->assertOk()->assertSee('hardness-weich', false);
    }

    public function test_versus_pages_and_english_routes(): void
    {
        $pair = \App\Http\Controllers\VersusController::allPairs()->first();
        [$x, $y] = explode('-vs-', $pair);
        $this->get('/vergleich/'.$pair)->assertOk()->assertSee('vs.');
        $this->get('/vergleich/'.$y.'-vs-'.$x)->assertRedirect('/vergleich/'.$pair);
        $this->get('/en/vergleich/'.$pair)->assertOk()->assertSee('<html lang="en">', false)->assertSee('Similar comparisons');
        $this->get('/en/finder')->assertOk()->assertSee('Which system is right for me?');
        $this->get('/en/index.html')->assertRedirect('/en');
        
        // only comparisons with enough shared data are offered to search engines
        $busy = \Illuminate\Support\Facades\Cache::lock('versus.indexable.first', 60);
        $busy->get();
        $this->assertCount(0, \App\Http\Controllers\VersusController::indexablePairs()); // another request is counting
        $busy->release();
        $strong = \App\Http\Controllers\VersusController::indexablePairs();
        $weak = \App\Http\Controllers\VersusController::allPairs()->diff($strong)->first();
        $this->get('/vergleich/'.$weak)->assertOk()->assertSee('content="noindex,follow', false);
        $sitemap = $this->get('/sitemap.xml')->assertOk()->assertDontSee('/vergleich/'.$weak.'<', false);
        foreach ($strong->take(1) as $pair) {
            $this->get('/vergleich/'.$pair)->assertOk()->assertSee('content="index,follow', false);
            $sitemap->assertSee('/en/vergleich/'.$pair, false);
        }
    }

    public function test_outreach_drafts_need_approval_and_sending_is_off_by_default(): void
    {
        \Illuminate\Support\Facades\Mail::fake();
        $brand = \App\Models\Brand::create(['name' => 'Acme Wasser', 'slug' => 'acme-wasser', 'website' => 'https://acme.de', 'contact_email' => 'info@acme.de']);
        Product::create(['slug' => 'acme-ro', 'brand_id' => $brand->id, 'brand_name' => 'Acme Wasser', 'name' => 'RO 1', 'status' => 'published', 'price' => 400]);

        $this->artisan('wasser:outreach')->assertSuccessful();
        $this->assertSame(0, \App\Models\OutreachMessage::count()); // the manufacturer's own page was not read yet
        $this->artisan('wasser:missing-data acme-ro --checked --note="Gibt es das Gerät auch in Weiß?"')->assertSuccessful();
        $this->artisan('wasser:outreach')->assertSuccessful();
        $msg = \App\Models\OutreachMessage::firstOrFail();
        $this->assertSame('draft', $msg->status);
        $this->assertSame('de', $msg->locale);
        $this->assertStringContainsString('Acme Wasser RO 1', $msg->body);
        $this->assertStringContainsString('Ersatzfilter', $msg->body);
        $this->assertStringContainsString('auch in Weiß?', $msg->body);
        \Illuminate\Support\Facades\Mail::assertNothingSent();

        $msg->update(['status' => 'approved']);
        $this->artisan('wasser:outreach --send')->assertSuccessful();
        \Illuminate\Support\Facades\Mail::assertNothingSent(); // WASSER_OUTREACH_ENABLED is off

        config(['wasser.outreach.enabled' => true, 'wasser.outreach.from' => 'daten@wasser.market']);
        $this->artisan('wasser:outreach --send')->assertSuccessful();
        \Illuminate\Support\Facades\Mail::assertSent(\App\Mail\OutreachMail::class, fn ($m) => $m->hasTo('info@acme.de'));
        $this->assertSame('sent', $msg->fresh()->status);

        $this->artisan('wasser:outreach --plan')->assertSuccessful();
        $this->assertSame(1, \App\Models\OutreachMessage::count()); // no new request within 90 days, reminder only after 10 days
        $this->travel(11)->days();
        $this->artisan('wasser:outreach --plan')->assertSuccessful();
        $this->assertSame(1, \App\Models\OutreachMessage::where('kind', 'reminder')->count());
    }

    public function test_brand_pages_for_discovered_brands(): void
    {
        $brand = \App\Models\Brand::create(['name' => 'Durlem', 'slug' => 'durlem', 'website' => 'https://durlem.example', 'country' => 'BE']);
        \App\Models\Product::create(['slug' => 'durlem-vslim', 'brand_id' => $brand->id, 'brand_name' => 'Durlem', 'name' => 'VSlim 4+', 'status' => 'published']);
        \App\Models\Product::create(['slug' => 'durlem-hidden', 'brand_id' => $brand->id, 'brand_name' => 'Durlem', 'name' => 'Hidden Part', 'status' => 'review']);
        $this->get('/brands/durlem')->assertOk()->assertSee('VSlim 4+')->assertDontSee('Hidden Part')->assertSee('Offizielle Website');
        $pending = \App\Models\Brand::create(['name' => 'Pending', 'slug' => 'pending', 'discovery_status' => 'pending']);
        \App\Models\Product::create(['slug' => 'pending-x', 'brand_id' => $pending->id, 'brand_name' => 'Pending', 'name' => 'X', 'status' => 'published']);
        $this->get('/brands/pending')->assertRedirect('/brands');
        $this->get('/sitemap.xml')->assertOk()->assertSee('/brands/durlem');
        \App\Models\Page::updateOrCreate(['path' => 'brands'], ['type' => 'page', 'title' => 'Marken', 'in_sitemap' => true, 'raw_html' => null,
            'main_html' => '<main><p data-de="85 bekannte Hersteller" data-en="85 established manufacturers">85 bekannte Hersteller</p><div class="grid"><a class="brand-directory-card" href="/brands/bwt">BWT<p class="brand-meta">Germany · 3 Modelle</p></a><a class="brand-directory-card" href="/brands/durlem-old">Old<p class="brand-meta">— · 1 Modelle</p></a></div><div class="panel brand-empty" id="brandDirectoryEmpty" hidden></div></main>']);
        $html = $this->get('/brands')->assertOk()->getContent();
        $this->assertStringContainsString(substr_count($html, 'class="brand-directory-card"').' bekannte Hersteller', $html);
        $this->assertStringNotContainsString('85 bekannte Hersteller', $html);
        $this->assertStringNotContainsString('85 established manufacturers', $html);
        $this->assertStringContainsString('data-en="Belgium · 1 model"', $html);
        $this->assertStringContainsString('<p class="brand-meta" data-de="Germany · 3 Modelle" data-en="Germany · 3 models">', $html);
        $this->assertStringContainsString('data-de="— · 1 Modell" data-en="— · 1 model"', $html);
        $this->get('/brands')->assertSee('href="/brands/durlem"', false)
            ->assertSee('data-brand-country="belgium"', false)->assertSee('Belgien · 1 Modell');
        $this->get('/brands/durlem')->assertSee('Belgien')->assertSee('1 Wasseraufbereitungs-System mit');
    }

    public function test_english_pages_name_the_specs_in_english(): void
    {
        \App\Models\Product::create(['slug' => 'serie-e', 'brand_name' => 'Serie', 'name' => 'E', 'status' => 'published', 'specs' => ['Herkunftsland' => 'Italien', 'Einbaulage' => 'waagerecht', 'Sonderwort' => 'x', 'tankless' => true]]);
        $this->get('/en/products/serie-e')->assertOk()->assertSee('>Country of origin</td>', false)->assertSee('>Italy</td>', false)
            ->assertSee('>Installation position</td>', false)->assertSee('waagerecht')->assertSee('Sonderwort')->assertSee('>Tankless</td>', false)->assertSee('>Yes</td>', false);
        $this->get('/products/serie-e')->assertOk()->assertSee('>Herkunftsland</td>', false)->assertSee('>Italien</td>', false);
    }

    public function test_descriptions_are_translated_and_never_outdated(): void
    {
        $p = \App\Models\Product::create(['slug' => 'serie-t', 'brand_name' => 'Serie', 'name' => 'T', 'status' => 'published', 'summary' => 'Der Filter liefert 1,5 l/min und kostet 1.200 Euro.']);
        $file = tempnam(sys_get_temp_dir(), 'tr');
        file_put_contents($file, json_encode(['serie-t' => 'The filter delivers 1.8 l/min and costs 1,200 euros.', 'none' => 'x']));
        $this->artisan('wasser:translations', ['file' => $file])->expectsOutputToContain('0 imported, 2 refused')->assertSuccessful();
        file_put_contents($file, json_encode(['serie-t' => 'The filter delivers 1.5 l/min and costs 1,200 euros.']));
        $this->artisan('wasser:translations', ['file' => $file])->expectsOutputToContain('1 imported, 0 refused')->assertSuccessful();
        unlink($file);
        $this->get('/en/products/serie-t')->assertOk()->assertSee('The filter delivers 1.5 l/min')->assertDontSee('>Der Filter liefert', false);
        $this->get('/products/serie-t')->assertOk()->assertSee('>Der Filter liefert', false);
        $p->update(['summary' => 'Der Filter liefert jetzt 2 l/min.']);
        $this->get('/en/products/serie-t')->assertOk()->assertSee('liefert jetzt 2 l/min')->assertDontSee('The filter delivers');
        $this->assertNull(\App\Console\Commands\TranslateSummaries::problem('Reicht für 4 000 Liter.', 'Lasts for 4,000 litres.'));
        $this->artisan('wasser:translations', ['--missing' => 5000])->expectsOutputToContain('serie-t')->assertSuccessful();
    }

    public function test_shop_prices_are_listed_by_size_without_a_common_price(): void
    {
        $p = \App\Models\Product::create(['slug' => 'serie-x', 'brand_name' => 'Serie', 'name' => 'X', 'status' => 'published', 'extra' => ['shop_prices' => [
            ['shop' => 'shop.example', 'url' => 'https://shop.example/b', 'variant' => '1"', 'article' => '101835', 'price_eur' => 1149.67, 'checked_at' => '2026-12-24', 'note' => 'internal remark'],
            ['shop' => 'shop.example', 'url' => 'https://shop.example/a', 'variant' => '3/4"', 'article' => '101830', 'price_eur' => 145.83],
            ['shop' => 'bad.example', 'url' => 'javascript:alert(1)', 'variant' => '2"', 'price_eur' => 10],
        ]]]);
        $this->get('/products/serie-x')->assertOk()->assertSeeInOrder(['Preise nach Ausführung', '101830', '145,83 €', '101835', '1.149,67 €', '24.12.2026'])
            ->assertDontSee('internal remark')->assertDontSee('javascript:alert')->assertSee('Preis auf Anfrage');
        $p->update(['extra' => ['shop_prices' => [['url' => 'https://shop.example/ch', 'variant' => 'DN 25', 'price' => 1199, 'currency' => 'CHF', 'vat' => 'unclear']]]]);
        $this->get('/products/serie-x')->assertOk()->assertSee('1.199,00 CHF')->assertDontSee('Preise inkl. MwSt.');
        $p->update(['extra' => ['shop_prices' => 'x']]);
        $this->get('/products/serie-x')->assertOk()->assertDontSee('shop-preise');
    }

    public function test_prices_keep_their_currency(): void
    {
        $p = \App\Models\Product::create(['slug' => 'osmodyn-duo', 'brand_name' => 'Osmodyn', 'name' => 'Duo', 'status' => 'published', 'price' => 1062, 'currency' => 'CHF']);
        $this->assertSame('1.062 CHF', $p->compareCard()['price']);
        $this->assertSame('1.062 CHF', $p->money(1062));
        $p->update(['currency' => 'GBP', 'extra' => ['price_excl_vat' => true]]);
        $this->assertSame('1.062 £ zzgl. MwSt.', $p->fresh()->compareCard()['price']);
        $this->assertNull(\App\Support\Tco::for($p->fresh()));
        $this->assertSame('€', \App\Models\Product::currencySymbol(null));
    }

    public function test_broken_addresses_redirect(): void
    {
        $brand = \App\Models\Brand::create(['name' => 'Judo', 'slug' => 'judo-x', 'website' => 'https://judo.example']);
        \App\Models\Product::create(['slug' => 'jx-judo-i-fill', 'brand_id' => $brand->id, 'brand_name' => 'Judo', 'name' => 'i-fill', 'status' => 'published']);
        \App\Models\Product::create(['slug' => 'jx-judo-old-part', 'brand_id' => $brand->id, 'brand_name' => 'Judo', 'name' => 'Part', 'status' => 'review']);
        $this->get('/products/products/jx-judo-i-fill')->assertRedirect('/products/jx-judo-i-fill')->assertStatus(301);
        $this->get('/products/jx-judo-i-fill')->assertOk();
        $this->get('/products/jx-judo-i-fill-weiss')->assertRedirect('/products/jx-judo-i-fill')->assertStatus(301);
        $this->get('/products/jx-judo-old-part')->assertRedirect('/brands/judo-x')->assertStatus(302);
        $this->get('/products/nothing-like-this')->assertNotFound();
        $this->get('/brands/unknown-brand')->assertNotFound();
        $this->get('/some/old/page')->assertNotFound();
        $this->get('/assets/img/missing.jpg')->assertNotFound();
        $this->get('/vergleich/jx-judo-i-fill')->assertRedirect('/products/jx-judo-i-fill');
        $this->get('/professionals/anfrage')->assertRedirect('/professionals');
    }

    public function test_stored_brand_page_lists_new_products(): void
    {
        $brand = \App\Models\Brand::create(['name' => 'Sydrox', 'slug' => 'sydrox', 'website' => 'https://sydrox.example']);
        \App\Models\Product::create(['slug' => 'sydrox-old', 'brand_id' => $brand->id, 'brand_name' => 'Sydrox', 'name' => 'Old One', 'status' => 'published']);
        \App\Models\Product::create(['slug' => 'sydrox-new', 'brand_id' => $brand->id, 'brand_name' => 'Sydrox', 'name' => 'New Osmo', 'status' => 'published']);
        \App\Models\Page::create(['path' => 'brands/sydrox', 'type' => 'page', 'title' => 'Sydrox', 'in_sitemap' => true,
            'main_html' => '<main><a href="/products/sydrox-old">Old One</a></main>']);
        $html = $this->get('/brands/sydrox')->assertOk()->getContent();
        $this->assertStringContainsString('New Osmo', $html);
        $this->assertSame(1, substr_count($html, 'Old One'));
    }

    public function test_stored_pages_show_the_database_price(): void
    {
        $p = \App\Models\Product::create(['slug' => 'lp-drop', 'brand_name' => 'LP', 'name' => 'Drop', 'status' => 'published', 'price' => 1497, 'currency' => 'EUR',
            'extra' => ['compare_card' => ['id' => 'lp-drop', 'brand' => 'LP', 'name' => 'Drop', 'price' => '1.490 €', 'priceValue' => 1490]]]);
        $p->page()->create(['path' => 'products/lp-drop', 'type' => 'product', 'title' => 'Drop', 'in_sitemap' => true,
            'head_html' => '<script type="application/ld+json">{"@type":"Product","offers":{"price": "1490.00","priceCurrency":"EUR"}}</script>',
            'main_html' => '<main><div class="price">1.490 €</div></main>']);
        $html = $this->get('/products/lp-drop')->assertOk()->getContent();
        $this->assertStringContainsString('<div class="price">1.497 €</div>', $html);
        $this->assertStringContainsString('"price": "1497.00"', $html);
        $this->assertStringNotContainsString('1.490 €', $html);
        $this->assertSame('1.497 €', $p->fresh()->compareCard()['price']);
    }

    public function test_stored_english_texts_are_german_on_german_pages(): void
    {
        $html = '<html><head></head><body><div class="breadcrumbs">Home / Compare</div><p class="lead">Select two to four products to compare performance, filtration claims, maintenance and ownership costs.</p></body></html>';
        $de = \App\Support\HtmlLocalizer::localize($html, 'de', '/compare');
        $this->assertStringContainsString('Startseite / Vergleichen', $de);
        $this->assertStringContainsString('Wählen Sie zwei bis vier Produkte', $de);
        $this->assertStringContainsString('Select two to four products', \App\Support\HtmlLocalizer::localize($html, 'en', '/compare'));
    }

    public function test_stored_cards_get_english_labels(): void
    {
        $card = '<div class="product-card" data-product-id="x1"><a class="photo" href="products/x1"></a><div class="brand">A</div><h3>X1</h3><div class="rating">Herstellerdaten</div><div class="price">1 €</div><div class="specs"><span>Technologie: RO</span><span>Installation: U</span><span>Tanklos: Ja</span></div><div class="actions"><a class="btn small" href="products/x1">Alle Daten</a><button class="btn small" data-compare="x1">+ Compare</button></div></div>';
        $out = \App\Support\LivePrices::cardLabels($card);
        $this->assertStringContainsString('data-en="All data"', $out);
        $this->assertStringContainsString('data-en="Technology"', $out);
        $this->assertStringContainsString('data-en="Yes"', $out);
        $this->assertStringContainsString('data-en="Manufacturer data"', $out);
    }

    public function test_reading_product_pages_does_not_use_up_the_form_limits(): void
    {
        for ($i = 0; $i < 15; $i++) {
            $this->getJson('/api/reviews?product_id=pearl')->assertOk();
        }
        $this->post('/professionals/eintragen', ['name' => 'Limit GmbH', 'city' => 'Bonn', 'plz_prefixes' => '53', 'specialties' => ['Wartung'], 'email' => 'a@example.test', 'consent' => 1])
            ->assertRedirect()->assertSessionHas('installer_ok');
        $this->postJson('/api/reviews', ['product_id' => 'pearl', 'rating' => 5, 'comment' => 'Sehr gutes Wasser, leise.'])->assertCreated();
    }

    public function test_blocked_installer_form_keeps_the_input_and_explains(): void
    {
        for ($i = 0; $i < 10; $i++) {
            $this->from('/professionals/eintragen')->post('/professionals/eintragen', ['name' => 'Limit GmbH']);
        }
        $this->from('/professionals/eintragen')->post('/professionals/eintragen', ['name' => 'Limit GmbH'])
            ->assertRedirect('/professionals/eintragen')->assertSessionHasInput('name', 'Limit GmbH')
            ->assertSessionHasErrors(['throttle' => 'Zu viele Versuche. Bitte versuchen Sie es in 10 Min. erneut.']);
    }

    public function test_hidden_products_leave_stored_brand_pages_directory_and_sitemap(): void
    {
        $brand = \App\Models\Brand::create(['name' => 'Blancox', 'slug' => 'blancox', 'website' => 'https://blancox.example']);
        $card = fn ($id) => '<div class="product-card" data-product-id="'.$id.'"><h3>'.$id.'</h3><div class="price">1 €</div><div class="actions"><a class="btn small" href="../products/'.$id.'">Alle Daten</a><button class="btn small" data-compare="'.$id.'">+ Compare</button></div></div>';
        foreach (['blancox-a', 'blancox-b'] as $slug) {
            $p = \App\Models\Product::create(['slug' => $slug, 'brand_id' => $brand->id, 'brand_name' => 'Blancox', 'name' => $slug, 'status' => 'published']);
            $p->page()->create(['path' => 'products/'.$slug, 'type' => 'product', 'title' => $slug, 'in_sitemap' => true, 'main_html' => '<main></main>']);
        }
        $page = \App\Models\Page::create(['path' => 'brands/blancox', 'type' => 'page', 'title' => 'Blancox', 'in_sitemap' => true,
            'main_html' => '<main><dl><dt>Modelle</dt><dd>2</dd></dl>'.$card('blancox-a').$card('blancox-b').'</main>']);
        \App\Models\Page::updateOrCreate(['path' => 'brands'], ['type' => 'page', 'title' => 'Marken', 'raw_html' => null,
            'main_html' => '<main><a class="brand-directory-card" href="/brands/blancox">Blancox</a></main>']);

        \App\Models\Product::where('slug', 'blancox-a')->update(['status' => 'review']);
        $this->get('/brands/blancox')->assertOk()->assertDontSee('data-product-id="blancox-a"', false)
            ->assertSee('data-product-id="blancox-b"', false)->assertSee('<dd>1</dd>', false);
        $this->get('/sitemap.xml')->assertDontSee('products/blancox-a')->assertSee('products/blancox-b')->assertSee('brands/blancox');

        \App\Models\Product::where('slug', 'blancox-b')->update(['status' => 'review']);
        $this->get('/brands/blancox')->assertRedirect('/brands')->assertStatus(302);
        $this->get('/brands')->assertOk()->assertDontSee('/brands/blancox"', false);
        $this->get('/sitemap.xml')->assertDontSee('blancox');
    }
}
