<?php

namespace Tests\Feature;

use App\Models\CommunityQuestion;
use App\Models\Product;
use App\Models\Review;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class CommunityTest extends TestCase
{
    use RefreshDatabase;

    private function review(string $body, array $data = []): Review
    {
        $p = Product::firstOrCreate(['slug' => $data['slug'] ?? 'acme-one'], ['brand_name' => 'Acme', 'name' => $data['slug'] ?? 'One', 'status' => 'published']);
        unset($data['slug']);

        return Review::create($data + ['product_id' => $p->id, 'author' => 'Kundenmeinung (shop.example)', 'rating' => 5, 'body' => $body, 'status' => 'approved',
            'source_name' => 'shop.example', 'source_url' => 'https://shop.example/x', 'source_date' => '2026-01-02']);
    }

    public function test_external_reviews_are_listed_with_their_origin_but_without_the_source(): void
    {
        $this->review('Das Gerät ist sehr leise.', ['body_en' => 'The device is very quiet.', 'source_author' => 'Real Name']);
        $this->review('Wartet noch.', ['status' => 'pending']);
        $this->get('/community')->assertOk()->assertSee('1 Erfahrungen zu 1 Geräten')->assertSee('Das Gerät ist sehr leise.')->assertSee('Woher stammen die Bewertungen?')
            ->assertSee('/community/lautstaerke', false)->assertDontSee('Wartet noch.')->assertDontSee('shop.example')->assertDontSee('Real Name')->assertDontSee('AggregateRating');
        $this->get('/en/community')->assertOk()->assertSee('The device is very quiet.')->assertSee('/en/community/lautstaerke', false);
    }

    public function test_filters_search_and_order(): void
    {
        $this->review('Einbau war einfach.', ['rating' => 5]);
        $this->review('Die Pumpe ist zu laut.', ['rating' => 2, 'slug' => 'zeta']);
        $this->get('/community?sterne=kritisch')->assertSee('zu laut')->assertDontSee('Einbau war einfach')->assertSee('noindex,follow', false);
        $this->get('/community?q=acme+einbau')->assertSee('Einbau war einfach')->assertDontSee('zu laut');
        $this->get('/community?q=100%25')->assertSee('Zu dieser Auswahl gibt es nichts');
        $this->get('/community?sort=kritisch')->assertSeeInOrder(['zu laut', 'Einbau war einfach']);
        $this->get('/community?q[]=x&kategorie=nope&seite=abc')->assertOk();
    }

    public function test_topic_pages(): void
    {
        $this->review('Die Pumpe ist zu laut.', ['rating' => 2]);
        $this->review('Hält laut Hersteller viele Stoffe zurück.');
        $this->get('/community/lautstaerke')->assertOk()->assertSee('Die Pumpe ist zu laut.')->assertDontSee('viele Stoffe')->assertSee('index,follow', false)
            ->assertSee('<link rel="canonical" href="https://wasser.market/community/lautstaerke">', false);
        $this->get('/community/kalk')->assertRedirect('/community')->assertStatus(302);
        $this->get('/community/unknown')->assertRedirect('/community')->assertStatus(301);
        $this->get('/sitemap.xml')->assertSee('/community/lautstaerke</loc>', false)->assertDontSee('/community/kalk</loc>', false);
    }

    public function test_questions_and_answers_appear_after_approval(): void
    {
        Mail::fake();
        config(['wasser.admin_email' => 'admin@example.com']);
        $p = Product::create(['slug' => 'acme-two', 'brand_name' => 'Acme', 'name' => 'Two', 'status' => 'published']);
        $this->post('/community/fragen', ['title' => 'Kurz'])->assertSessionHasErrorsIn('question', ['title']);
        $this->post('/community/fragen', ['title' => 'Eine Frage von einem Bot?', 'website' => 'x'])->assertRedirect('/community#frage-stellen');
        $this->assertSame(0, CommunityQuestion::count());
        $this->post('/community/fragen', ['title' => 'Passt das <b>Gerät</b> für Härte 20?', 'product' => 'acme-two'])->assertRedirect('/community#frage-stellen');
        Mail::assertSentCount(1);
        $q = CommunityQuestion::sole();
        $this->assertSame($p->id, $q->product_id);
        $this->get('/community')->assertDontSee('Härte 20');
        $this->get($q->path())->assertNotFound();

        $q->update(['status' => 'approved']);
        $this->get('/community')->assertSee('Härte 20')->assertDontSee('<b>Gerät</b>', false);
        $this->get($q->path())->assertOk()->assertSee('noindex', false)->assertDontSee('QAPage');
        $this->post($q->path().'/antwort', ['body' => 'Ja, bei uns läuft es seit Jahren.', 'name' => 'Kim'])->assertRedirect($q->path().'#antworten');
        $this->get($q->path())->assertDontSee('seit Jahren');
        $this->get('/sitemap.xml')->assertDontSee($q->path(), false);

        $q->answers()->update(['status' => 'approved']);
        $this->get($q->path())->assertSee('seit Jahren')->assertSee('QAPage')->assertSee('index,follow', false);
        $this->get('/en'.$q->path())->assertOk()->assertSee('noindex', false);
        $this->get('/sitemap.xml')->assertSee($q->path(), false);
    }

    public function test_admin_sees_questions(): void
    {
        $q = CommunityQuestion::create(['title' => 'Wie oft wechseln?', 'locale' => 'de']);
        $q->answers()->create(['body' => 'Einmal im Jahr.']);
        $admin = \App\Models\User::factory()->create();
        $admin->forceFill(['is_admin' => true])->save();
        $this->actingAs($admin)->get('/admin/community-questions')->assertOk()->assertSee('Wie oft wechseln?');
        $this->get("/admin/community-questions/{$q->id}/edit")->assertOk()->assertSee('Antwort schreiben');
    }
}
