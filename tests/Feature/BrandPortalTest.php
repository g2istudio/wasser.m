<?php

namespace Tests\Feature;

use App\Filament\Brand\Pages\Register;
use App\Filament\Brand\Resources\Brands\Pages\EditBrand;
use App\Filament\Brand\Resources\Products\Pages\CreateProduct;
use App\Filament\Brand\Resources\Products\Pages\EditProduct;
use App\Filament\Brand\Resources\Products\Pages\ListProducts;
use App\Filament\Brand\Resources\Reviews\Pages\ListReviews;
use App\Filament\Resources\BrandMembers\Pages\ListBrandMembers;
use App\Models\Brand;
use App\Models\BrandMember;
use App\Models\Category;
use App\Models\Product;
use App\Models\User;
use App\Services\AgentProductImporter;
use App\Services\BrandCatalog;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class BrandPortalTest extends TestCase
{
    use RefreshDatabase;

    private Brand $brand;

    private Brand $other;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        \App\Support\Taxonomy::ensureCategories();
        $this->brand = Brand::create(['slug' => 'acme', 'name' => 'Acme', 'website' => 'https://www.acme.de']);
        $this->other = Brand::create(['slug' => 'rival', 'name' => 'Rival']);
        $this->user = User::factory()->create(['is_admin' => false]);
        BrandMember::create(['user_id' => $this->user->id, 'brand_id' => $this->brand->id, 'brand_name' => 'Acme', 'status' => 'approved']);
        Filament::setCurrentPanel('brand');
    }

    private function product(array $attributes = []): Product
    {
        return Product::create($attributes + ['slug' => 'acme-x1', 'brand_id' => $this->brand->id, 'brand_name' => 'Acme', 'name' => 'X1', 'price' => 499.9,
            'category_id' => Category::where('slug', 'under-sink-ro')->value('id'), 'category_label' => 'Under Sink RO', 'status' => 'published',
            'source_url' => 'https://www.acme.de/x1', 'specs' => ['flow_l_min' => 2, 'tankless' => true, 'nested' => ['a' => 1]]]);
    }

    public function test_registration_waits_for_the_admin(): void
    {
        Notification::fake();
        Livewire::withQueryParams(['brand' => 'acme'])->test(Register::class)->assertSet('data.brand_id', $this->brand->id)
            ->fillForm(['name' => 'Eva', 'email' => 'eva@acme.de', 'password' => 'Secret-123456', 'passwordConfirmation' => 'Secret-123456', 'role' => 'Marketing', 'phone' => '+49 30 123456', 'consent' => true, 'is_admin' => true])
            ->call('register')->assertHasNoFormErrors();
        $eva = User::where('email', 'eva@acme.de')->firstOrFail();
        $this->assertFalse((bool) $eva->is_admin);
        $member = $eva->brandMembers()->firstOrFail();
        $this->assertSame('pending', $member->status);
        $this->assertSame([], $eva->brandIds());

        // unconfirmed address: only the confirmation page; confirmed but not approved: overview without products
        $this->actingAs($eva)->get('/brand-portal')->assertRedirectContains('email-verification');
        $eva->markEmailAsVerified();
        $this->get('/brand-portal?lang=de')->assertOk()->assertSee('Wir prüfen Ihre Anfrage');
        $this->get('/brand-portal/products')->assertForbidden();
        $this->get('/admin')->assertForbidden();

        $admin = User::factory()->create(['is_admin' => true]);
        Filament::setCurrentPanel('admin');
        $this->actingAs($admin);
        Livewire::test(ListBrandMembers::class)->assertSee('Domain passt zur Marke')->callTableAction('approve', $member);
        $this->assertSame([$this->brand->id], $eva->brandIds());
        $this->actingAs($eva)->get('/brand-portal/products')->assertOk();

        Filament::setCurrentPanel('admin');
        $this->actingAs($admin);
        Livewire::test(ListBrandMembers::class)->callTableAction('reject', $member);
        $this->actingAs($eva)->get('/brand-portal/products')->assertForbidden();
    }

    public function test_the_request_needs_an_address_on_the_brand_domain(): void
    {
        Notification::fake();
        $form = fn (array $data) => tap(Livewire::test(Register::class), fn () => \Illuminate\Support\Facades\Cache::flush())->fillForm($data + ['name' => 'Eva', 'password' => 'Secret-123456', 'passwordConfirmation' => 'Secret-123456', 'role' => 'Marketing', 'phone' => '+49 30 123456', 'consent' => true])->call('register');

        // the website in the catalogue counts, a website sent along by the applicant does not
        foreach (['eva@gmail.com', 'eva@acme.de.evil.com', 'eva@notacme.de', 'eva@evil.com'] as $email) {
            $form(['brand_id' => $this->brand->id, 'email' => $email, 'brand_website' => 'https://evil.com'])->assertHasFormErrors(['email'])->assertSee('name@acme.de');
        }
        // brand without a website and unknown brand: the applicant names the website, and the address must match it
        $form(['brand_id' => $this->other->id, 'email' => 'eva@rival.de'])->assertHasFormErrors(['brand_website']);
        $form(['brand_id' => $this->other->id, 'email' => 'eva@acme.de', 'brand_website' => 'https://rival.de'])->assertHasFormErrors(['email']);
        $form(['new_brand' => 'Neu', 'email' => 'eva@gmail.com', 'brand_website' => 'https://www.facebook.com/neu'])->assertHasFormErrors(['brand_website']);
        $this->assertSame(1, BrandMember::count());

        $form(['brand_id' => $this->other->id, 'email' => 'eva@rival.de', 'brand_website' => 'https://www.rival.de/shop'])->assertHasNoFormErrors();
        $member = BrandMember::latest('id')->firstOrFail();
        $this->assertSame([$this->other->id, 'https://www.rival.de/shop'], [$member->brand_id, $member->website]);
        $this->assertStringContainsString('angegebenen Website rival.de', \App\Filament\Resources\BrandMembers\BrandMemberResource::check($member));
    }

    public function test_another_brand_can_only_be_requested_with_a_matching_account(): void
    {
        $this->other->update(['website' => 'https://rival.de']);
        $this->actingAs($this->user);
        $ask = fn () => Livewire::test(\App\Filament\Brand\Pages\Dashboard::class)->callAction('requestBrand', ['brand_id' => $this->other->id, 'role' => 'Vertrieb', 'phone' => '+49 30 123456']);
        $ask()->assertHasActionErrors(['brand_id']);
        Livewire::test(\App\Filament\Brand\Pages\Dashboard::class)
            ->callAction('requestBrand', ['new_brand' => 'Neu', 'brand_website' => 'https://neu.de', 'role' => 'Vertrieb', 'phone' => '+49 30 123456'])->assertHasActionErrors(['brand_website']);
        $this->assertSame(1, BrandMember::count());
        $this->user->update(['email' => 'eva@rival.de']);
        $ask()->assertHasNoActionErrors();
        $this->assertSame(2, BrandMember::count());
    }

    public function test_brand_page_shows_the_claim_button_until_the_brand_is_looked_after(): void
    {
        $this->product(['slug' => 'rival-r1', 'brand_id' => $this->other->id, 'brand_name' => 'Rival']);
        $this->product();
        $this->get('/brands/rival')->assertOk()->assertSee('Das ist meine Marke')->assertSee('/brand-portal/register?brand=rival', false);
        $this->get('/brands/acme')->assertOk()->assertDontSee('Das ist meine Marke')->assertSee('Zugang anfragen');
        $stored = \App\Support\BrandGrid::syncBrandPage('<main><h1>Rival</h1><p class="lead">Text</p><section>x</section></main>', $this->other);
        $this->assertStringContainsString('<p class="lead">Text</p><div class="brand-claim">', str_replace("\n", '', $stored));
        $this->assertSame(1, substr_count($stored, 'brand-portal/register'));
    }

    public function test_with_a_mailer_the_request_needs_the_code_from_the_mail(): void
    {
        config(['mail.default' => 'smtp', 'mail.mailers.smtp.transport' => 'array', 'wasser.admin_email' => 'chef@site.test']);
        $sent = fn () => app('mailer')->getSymfonyTransport()->messages()->map(fn ($m) => $m->getOriginalMessage());
        $to = fn (string $address) => $sent()->filter(fn ($m) => $m->getTo()[0]->getAddress() === $address);

        // Acme is managed by $this->user already, so this is a dispute as well
        Livewire::withQueryParams(['brand' => 'acme'])->test(Register::class)
            ->fillForm(['name' => 'Eva', 'email' => 'eva@acme.de', 'password' => 'Secret-123456', 'passwordConfirmation' => 'Secret-123456', 'role' => 'Marketing', 'phone' => '+49 30 123456', 'consent' => true])
            ->call('register')->assertHasNoFormErrors();
        $eva = User::where('email', 'eva@acme.de')->firstOrFail();
        $member = $eva->brandMembers()->firstOrFail();
        $this->assertCount(1, $sent());
        $this->assertSame(1, preg_match('/\b(\d{6})\b/', $to('eva@acme.de')->first()->getTextBody(), $code));
        $this->assertTrue($member->awaitsCode());
        $this->assertSame(0, BrandMember::submitted()->count());

        // the admin sees it apart and cannot approve it
        $admin = User::factory()->create(['is_admin' => true]);
        Filament::setCurrentPanel('admin');
        $this->actingAs($admin);
        Livewire::test(ListBrandMembers::class)->assertCanNotSeeTableRecords([$member])->set('activeTab', 'waiting')->assertCanSeeTableRecords([$member])->assertTableActionHidden('approve', $member);

        Filament::setCurrentPanel('brand');
        $this->actingAs($eva);
        $page = fn () => Livewire::test(\App\Filament\Brand\Pages\ConfirmEmail::class);
        $wrong = $code[1] === '000000' ? '111111' : '000000';
        $page()->fillForm(['code' => $wrong])->call('verify')->assertHasErrors('data.code');
        $this->assertFalse($eva->fresh()->hasVerifiedEmail());
        $page()->fillForm(['code' => $code[1]])->call('verify')->assertHasNoErrors()->assertRedirect();
        $this->assertTrue($eva->fresh()->hasVerifiedEmail());
        $this->assertStringContainsString('Streitfall', $to('chef@site.test')->first()->getSubject());
        $this->assertStringNotContainsString('eva@acme.de', $to($this->user->email)->first()->getTextBody());

        // the owner sees the dispute in the portal, the admin hands the brand over
        $this->flushSession();
        $this->actingAs($this->user)->get('/brand-portal?lang=de')->assertOk()->assertSee('Eine weitere Person möchte Acme verwalten')->assertDontSee('eva@acme.de');
        Filament::setCurrentPanel('admin');
        $this->actingAs($admin);
        Livewire::test(ListBrandMembers::class)->assertSee('Streitfall')->assertSee('+49 30 123456')->callTableAction('takeOver', $member->fresh());
        $this->assertSame([$this->brand->id], $eva->fresh()->brandIds());
        $this->assertSame([], $this->user->fresh()->brandIds());
    }

    public function test_the_code_cannot_be_guessed(): void
    {
        config(['mail.default' => 'smtp', 'mail.mailers.smtp.transport' => 'array']);
        \App\Support\EmailCode::send($this->user);
        preg_match('/\b(\d{6})\b/', app('mailer')->getSymfonyTransport()->messages()->last()->getOriginalMessage()->getTextBody(), $code);
        for ($i = 0; $i < 5; $i++) {
            $this->assertFalse(\App\Support\EmailCode::check($this->user, 'x'.$i));
        }
        $this->assertFalse(\App\Support\EmailCode::check($this->user, $code[1]));
    }

    public function test_a_listed_brand_cannot_be_entered_as_a_new_one(): void
    {
        $this->product();
        Livewire::test(Register::class)->fillForm(['new_brand' => 'ACME', 'brand_website' => 'https://evil.com', 'email' => 'eva@evil.com', 'name' => 'Eva', 'password' => 'Secret-123456', 'passwordConfirmation' => 'Secret-123456', 'role' => 'Marketing', 'phone' => '+49 30 123456', 'consent' => true])
            ->call('register')->assertHasFormErrors(['new_brand']);
        $member = BrandMember::request(User::factory()->create(['email' => 'eva@evil.com']), ['new_brand' => 'Acme', 'brand_website' => 'https://evil.com']);
        $check = \App\Filament\Resources\BrandMembers\BrandMemberResource::check($member);
        $this->assertStringContainsString('andere Domain als die Marke (acme.de)', $check);
        $this->assertStringContainsString('STREITFALL', $check);
    }

    public function test_a_new_address_in_the_profile_has_to_fit_the_brand(): void
    {
        config(['mail.default' => 'smtp', 'mail.mailers.smtp.transport' => 'array']);
        $this->user->update(['email' => 'max@acme.de']);
        $this->actingAs($this->user);
        $change = fn (string $email) => Livewire::test(\App\Filament\Brand\Pages\Profile::class)->fillForm(['email' => $email, 'currentPassword' => 'password'])->call('save');
        $change('max@gmail.com')->assertHasFormErrors(['email']);
        $change('neu@acme.de')->assertHasNoFormErrors();
        $this->assertSame('neu@acme.de', $this->user->fresh()->email);
        $this->assertFalse($this->user->fresh()->hasVerifiedEmail());
    }

    public function test_verified_brands_carry_the_mark(): void
    {
        $this->product();
        $foreign = $this->product(['slug' => 'rival-r1', 'brand_id' => $this->other->id, 'brand_name' => 'Rival', 'name' => 'R1']);
        $mark = 'verified-badge" data-de="✓';
        $this->get('/brands/acme')->assertSee($mark, false);
        $this->get('/brands/rival')->assertDontSee($mark, false);
        $this->assertTrue($this->brand->products()->first()->compareCard()['brand_verified']);
        $this->assertArrayNotHasKey('brand_verified', $foreign->compareCard());
        $card = fn (string $slug) => '<div class="product-card" data-product-id="'.$slug.'"><div class="brand">X</div><div class="price">1</div><button></button></div></div>';
        $html = \App\Support\LivePrices::cards($card('acme-x1').$card('rival-r1'));
        $this->assertSame(1, substr_count($html, $mark));
        $directory = \App\Support\BrandGrid::sync('<main></main>');
        $this->assertSame(1, substr_count($directory, $mark));

        BrandMember::first()->reject();
        $this->get('/brands/acme')->assertDontSee($mark, false)->assertSee('Das ist meine Marke');
    }

    public function test_company_domain(): void
    {
        foreach ([['a@acme.de', 'https://www.acme.de/x', true], ['a@mail.acme.de', 'acme.de', true], ['a@acme.de', 'https://shop.acme.de', true], ['A@ACME.DE', 'HTTPS://ACME.DE', true],
            ['a@müller.de', 'https://xn--mller-kva.de', true], ['a@acme.com', 'https://acme.de', false], ['a@gmail.com', 'https://gmail.com', false],
            ['a@myshopify.com', 'https://acme.myshopify.com', false], ['', 'https://acme.de', false], ['a@acme.de', null, false]] as [$mail, $site, $ok]) {
            $this->assertSame($ok, \App\Support\CompanyDomain::matches($mail, $site), $mail.' '.$site);
        }
    }

    public function test_admin_opens_an_account_without_mail_and_new_brands_are_created_on_approval(): void
    {
        Filament::setCurrentPanel('admin');
        $this->actingAs(User::factory()->create(['is_admin' => true]));
        Livewire::test(ListBrandMembers::class)
            ->callAction('open', ['brand_id' => $this->brand->id, 'name' => 'Max', 'email' => 'max@acme.de'])->assertHasNoActionErrors()->assertNotified();
        $max = User::where('email', 'max@acme.de')->firstOrFail();
        $this->assertSame([$this->brand->id], $max->brandIds());
        $this->assertTrue($max->hasVerifiedEmail());
        auth()->logout();
        $this->get(\App\Filament\Resources\BrandMembers\BrandMemberResource::resetUrl($max))->assertOk();

        $m = BrandMember::request($max, ['new_brand' => 'Neue Marke', 'brand_website' => 'https://neu.de']);
        $m->approve();
        $this->assertSame('Neue Marke', Brand::where('slug', 'neue-marke')->firstOrFail()->name);
        $this->get('/brands/neue-marke')->assertRedirect();
    }

    public function test_only_own_products_and_reviews_are_reachable(): void
    {
        $mine = $this->product();
        $foreign = $this->product(['slug' => 'rival-r1', 'brand_id' => $this->other->id, 'brand_name' => 'Rival', 'name' => 'R1']);
        $hidden = $this->product(['slug' => 'rival-r2', 'brand_id' => $this->other->id, 'brand_name' => 'Rival', 'name' => 'R2', 'status' => 'review']);
        $a = $mine->reviews()->create(['author' => 'Anna', 'rating' => 5, 'body' => 'Leise und gut.', 'status' => 'approved']);
        $pending = $mine->reviews()->create(['author' => 'Bot', 'rating' => 1, 'body' => 'Noch nicht geprüft', 'status' => 'pending']);
        $b = $foreign->reviews()->create(['author' => 'Ben', 'rating' => 1, 'body' => 'Laut.', 'status' => 'approved']);
        $this->actingAs($this->user);

        Livewire::test(ListProducts::class)->assertCanSeeTableRecords([$mine])->assertCanNotSeeTableRecords([$foreign]);
        $this->get('/brand-portal/products/'.$foreign->id.'/edit')->assertNotFound();
        $this->get('/brand-portal/brand-profile/'.$this->other->id.'/edit')->assertNotFound();
        $this->get('/products/rival-r2')->assertRedirect();
        foreach (['update' => [$foreign, ['name' => 'Hacked'], $this->user], 'withdraw' => [$foreign, $this->user], 'submit' => [$hidden, $this->user]] as $method => $args) {
            try {
                app(BrandCatalog::class)->{$method}(...$args);
                $this->fail($method.' must be refused');
            } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
                $this->assertSame(403, $e->getStatusCode());
            }
        }

        Livewire::test(ListReviews::class)->assertCanSeeTableRecords([$a])->assertCanNotSeeTableRecords([$b, $pending])
            ->callTableAction('reply', $a, ['text' => 'Vielen Dank! <script>alert(1)</script>'])->assertHasNoTableActionErrors();
        $this->getJson('/api/reviews?product_id=acme-x1')->assertJsonPath('data.0.reply.author', 'Acme')
            ->assertJsonPath('data.0.reply.text', 'Vielen Dank! ‹script>alert(1)‹/script>');
    }

    public function test_editing_changes_the_public_page_and_survives_the_import(): void
    {
        $p = $this->product();
        $this->actingAs($this->user);
        $page = Livewire::test(EditProduct::class, ['record' => $p->id]);
        $specs = array_values($page->get('data.specs'));
        $this->assertSame(['Durchfluss (l/min)', 'Tanklos'], array_column($specs, 'label'));
        $specs[] = ['key' => null, 'label' => 'Garantie', 'value' => '5 Jahre'];
        $page->fillForm(['name' => 'X1 Pro 3/4"', 'summary' => 'Neue Beschreibung <img src=x onerror=alert(1)>', 'price' => 549.5, 'specs' => $specs,
            'filters' => [['name' => 'Filter A', 'lifetime_months' => 12, 'price' => 40]],
            'certificates' => [['name' => 'NSF/ANSI 58', 'issuer' => 'NSF', 'url' => 'https://nsf.org/x']]])
            ->call('save')->assertHasNoFormErrors();

        $p->refresh();
        $this->assertSame('X1 Pro 3/4″', $p->name);
        // untouched values keep key and type, nested data stays
        $this->assertSame(['flow_l_min' => 2, 'tankless' => true, 'warranty' => '5 Jahre', 'nested' => ['a' => 1]], $p->specs);
        $this->assertSame(['name', 'summary', 'price', 'specs', 'certificates', 'filters'], $p->brand_fields);
        $this->get('/products/acme-x1')->assertOk()->assertSee('X1 Pro 3/4″')->assertSee('5 Jahre')->assertSee('549,50 €')->assertDontSee('<img src=x', false)
            ->assertSee('Filter A')->assertSee('NSF/ANSI 58')->assertDontSee('geprüft von WASSER.MARKET');
        $log = $p->drafts()->firstOrFail();
        $this->assertSame(['brand', 'applied', $this->user->id], [$log->source, $log->status, $log->user_id]);


        // the import may refresh what the brand did not touch, nothing else
        $card = ['identity' => ['brand' => ['value' => 'Acme'], 'model' => ['value' => 'X1']], 'taxonomy' => 'RO/UNDER_SINK_RO',
            'commercial' => ['current_price' => ['value' => 520], 'currency' => ['value' => 'EUR']],
            'system' => ['noise_db' => ['value' => 40]], 'image' => ['url' => 'https://www.acme.de/x1.jpg'],
            'sources' => ['manufacturer_url' => 'https://www.acme.de/x1'], 'replacement_filters' => [['name' => 'Agent filter']]];
        app(AgentProductImporter::class)->import($card, 'review');
        $p->refresh();
        $this->assertSame([549.5, 'X1 Pro 3/4″', '5 Jahre'], [$p->price, $p->name, $p->specs['warranty']]);
        $this->assertSame(['Filter A'], $p->replacementFilters()->pluck('name')->all());
        $draft = $p->drafts()->where('status', 'pending')->firstOrFail();
        $this->assertSame([], array_intersect(array_keys($draft->changes), ['name', 'price', 'specs', 'summary']));
        $draft->apply();
        $p->refresh();
        $this->assertSame('https://www.acme.de/x1.jpg', $p->image);
        $this->assertSame('NSF/ANSI 58', $p->extra['brand_certificates'][0]['name']);
    }

    public function test_a_draft_made_before_the_edit_does_not_undo_it(): void
    {
        $p = $this->product();
        $draft = $p->drafts()->create(['changes' => ['name' => ['X1', 'Old']], 'proposed' => ['name' => 'Old', 'extra' => []], 'status' => 'pending']);
        app(BrandCatalog::class)->update($p, ['name' => 'New'] + app(BrandCatalog::class)->toForm($p), $this->user);
        $draft->fresh()->apply();
        $this->assertSame('New', $p->fresh()->name);
    }

    public function test_new_product_needs_approval_and_can_be_sent_back(): void
    {
        Storage::fake('public');
        $this->actingAs($this->user);
        $form = ['name' => 'Z9', 'category_id' => Category::where('slug', 'water-softeners')->value('id'), 'price' => 99, 'currency' => 'EUR', 'summary' => 'Neu',
            'new_image' => UploadedFile::fake()->image('z9.jpg', 1600, 800)];
        Livewire::test(CreateProduct::class)->fillForm($form)->call('create')->assertHasNoFormErrors();
        $p = Product::where('slug', 'acme-z9')->firstOrFail();
        $this->assertSame(Product::STATUS_SUBMITTED, $p->status);
        $this->assertStringStartsWith('storage/media/products/acme-z9-', $p->image);
        Storage::disk('public')->assertExists(substr($p->image, 8));
        $this->assertSame([], Storage::disk('public')->files('brand-uploads'));

        $this->get('/products/acme-z9')->assertOk()->assertSee('noch nicht öffentlich')->assertHeader('X-Robots-Tag', 'noindex, nofollow');
        auth()->logout();
        $this->get('/products/acme-z9')->assertRedirect();

        Filament::setCurrentPanel('admin');
        $this->actingAs(User::factory()->create(['is_admin' => true]));
        Livewire::test(\App\Filament\Resources\Products\Pages\ListProducts::class)->callTableAction('sendBack', $p, ['note' => 'Bitte Quelle ergänzen']);
        $this->assertSame([Product::STATUS_DRAFT, 'Bitte Quelle ergänzen'], [$p->fresh()->status, $p->fresh()->review_note]);

        Filament::setCurrentPanel('brand');
        $this->actingAs($this->user);
        Livewire::test(EditProduct::class, ['record' => $p->id])->assertSee('Bitte Quelle ergänzen')->callAction('submit');
        $this->assertSame([Product::STATUS_SUBMITTED, null], [$p->fresh()->status, $p->fresh()->review_note]);

        $p->fresh()->update(['status' => 'published']);
        Livewire::test(EditProduct::class, ['record' => $p->id])->callAction('withdraw');
        $this->assertSame(Product::STATUS_WITHDRAWN, $p->fresh()->status);
        Livewire::test(EditProduct::class, ['record' => $p->id])->callAction('restore');
        $this->assertSame('published', $p->fresh()->status);

        Livewire::test(CreateProduct::class)->fillForm(['name' => 'Z10'] + array_diff_key($form, ['new_image' => 1]))->call('saveDraft')->assertHasNoFormErrors();
        $this->assertSame(Product::STATUS_DRAFT, Product::where('slug', 'acme-z10')->value('status'));
    }

    public function test_an_upload_path_cannot_point_at_other_files(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('reviews/1/a.jpg', 'x');
        $p = $this->product();
        try {
            app(BrandCatalog::class)->update($p, ['new_image' => 'reviews/1/a.jpg'] + app(BrandCatalog::class)->toForm($p), $this->user);
            $this->fail('must be refused');
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
            $this->assertSame(422, $e->getStatusCode());
        }
        Storage::disk('public')->assertExists('reviews/1/a.jpg');
    }

    public function test_migrated_pages_show_what_the_brand_changed(): void
    {
        $this->artisan('wasser:import-legacy')->assertSuccessful();
        $brand = Brand::where('slug', 'waterdrop')->firstOrFail();
        BrandMember::create(['user_id' => $this->user->id, 'brand_id' => $brand->id, 'brand_name' => 'Waterdrop', 'status' => 'approved']);
        $p = Product::where('slug', 'waterdrop-alkaline-ro-water-purifier-g5p500a')->firstOrFail();
        $catalog = app(BrandCatalog::class);
        $form = $catalog->toForm($p);

        // saving without a change locks nothing and keeps the stored page
        $catalog->update($p, $form, $this->user);
        $this->assertNull($p->fresh()->brand_fields);

        $catalog->update($p, ['name' => 'G5P500A Neuer Name', 'summary' => 'Text der Marke'] + $form, $this->user);
        $this->get('/products/'.$p->slug)->assertOk()->assertSee('G5P500A Neuer Name')->assertSee('Text der Marke')->assertDontSee('mit Wasserhahn</h1>', false);
        $this->get('/products')->assertOk()->assertSee('G5P500A Neuer Name')->assertDontSee('<h3>G5P500A Alkalische', false);
        $this->get('/data/catalog.js')->assertSee('G5P500A Neuer Name');
        $this->get('/brands/waterdrop')->assertSee('G5P500A Neuer Name')->assertSee('brand-portal/register?brand=waterdrop', false);

        $this->actingAs($this->user);
        Livewire::test(EditBrand::class, ['record' => $brand->id])->assertDontSee('contact_email')
            ->fillForm(['description_de' => 'Profil von uns', 'description_en' => 'Our own profile'])->call('save')->assertHasNoFormErrors();
        $this->get('/brands/waterdrop')->assertOk()->assertSee('Profil von uns')->assertSee('assets/brands/logos/waterdrop.webp', false);
        $this->get('/en/brands/waterdrop')->assertOk()->assertSee('>Our own profile<', false);
        $html = $this->get('/brands')->assertOk()->getContent();
        $this->assertSame(1, substr_count($html, 'href="/brands/waterdrop"'));

        // a repeated legacy import keeps the brand's work
        $this->artisan('wasser:import-legacy')->assertSuccessful();
        $this->assertSame('G5P500A Neuer Name', $p->fresh()->name);
        $this->assertSame('Profil von uns', $brand->fresh()->description_de);
    }
}
