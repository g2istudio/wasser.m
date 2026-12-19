<?php

namespace Tests\Feature;

use App\Models\Brand;
use App\Models\BrandContact;
use App\Models\CompanyCandidate;
use App\Models\DiscoveryBatch;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DiscoveryAdminTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_pages_for_batches_candidates_and_brand_contacts_render(): void
    {
        $brand = Brand::create(['name' => 'AquaOne', 'slug' => 'aquaone', 'website' => 'https://aquaone.example', 'discovery_status' => 'pending']);
        BrandContact::create(['brand_id' => $brand->id, 'email' => 'vertrieb@aquaone.example', 'phone' => '+49301234567', 'kind' => 'sales']);
        Product::create(['slug' => 'aquaone-ro-7', 'brand_id' => $brand->id, 'brand_name' => 'AquaOne', 'name' => 'RO 7', 'status' => 'review']);
        $batch = DiscoveryBatch::create(['number' => 1, 'status' => 'ready']);
        CompanyCandidate::create(['domain' => 'aquaone.example', 'name' => 'AquaOne', 'status' => 'ready', 'discovery_batch_id' => $batch->id, 'brand_id' => $brand->id, 'products_count' => 1, 'kind' => 'manufacturer']);
        CompanyCandidate::create(['domain' => 'shop.example', 'name' => 'Shop', 'status' => 'rejected', 'kind' => 'retailer']);

        $this->actingAs(User::factory()->create(['is_admin' => true]));
        $this->get('/admin/discovery-batches')->assertOk()->assertSee('Bereit zur Freigabe');
        $this->get('/admin/discovery-batches/'.$batch->id.'/edit')->assertOk()->assertSee('Partie freigeben');
        $this->get('/admin/company-candidates')->assertOk()->assertSee('shop.example');
        $this->get('/admin/brands/'.$brand->id.'/edit')->assertOk();
        \App\Models\FilterOffer::create(['brand_id' => $brand->id, 'url_hash' => sha1('u'), 'url' => 'https://aquaone.example/f', 'name' => 'Set RO 7', 'pending_product_ids' => [1]]);
        $this->get('/admin/filter-offers')->assertOk()->assertSee('Set RO 7');

        \Livewire\Livewire::test(\App\Filament\Resources\DiscoveryBatches\RelationManagers\CompaniesRelationManager::class,
            ['ownerRecord' => $batch, 'pageClass' => \App\Filament\Resources\DiscoveryBatches\Pages\EditDiscoveryBatch::class])
            ->assertSee('AquaOne')->assertSee('aquaone.example');
        \Livewire\Livewire::test(\App\Filament\Resources\Brands\RelationManagers\ProductsRelationManager::class,
            ['ownerRecord' => $brand, 'pageClass' => \App\Filament\Resources\Brands\Pages\EditBrand::class])->assertSee('RO 7');
        \Livewire\Livewire::test(\App\Filament\Resources\Brands\RelationManagers\ContactsRelationManager::class,
            ['ownerRecord' => $brand, 'pageClass' => \App\Filament\Resources\Brands\Pages\EditBrand::class])
            ->assertSee('vertrieb@aquaone.example')->assertSee('+49301234567');
    }

    public function test_agent_live_page_shows_running_jobs_and_batch(): void
    {
        $source = \App\Models\CrawlSource::create(['name' => 'Alb Filter (Partie 1)', 'kind' => 'domain', 'url' => 'https://alb.example']);
        \App\Models\CrawlJob::create(['crawl_source_id' => $source->id, 'status' => 'running', 'started_at' => now()->subMinutes(3), 'command' => ['discover', '--brand', 'Alb']]);
        \App\Models\CrawlJob::create(['status' => 'done', 'finished_at' => now(), 'command' => ['contacts', '--domain', 'https://riva.example'], 'stats' => ['contacts' => [['email' => 'a@riva.example']]]]);
        $batch = DiscoveryBatch::create(['number' => 1]);
        CompanyCandidate::create(['domain' => 'alb.example', 'name' => 'Alb Filter', 'status' => 'ready', 'discovery_batch_id' => $batch->id, 'products_count' => 9]);

        $this->actingAs(User::factory()->create(['is_admin' => true]));
        $this->get('/admin/agent-live')->assertOk()
            ->assertSee('Website durchsuchen: Alb Filter (Partie 1)')
            ->assertSee('Kontakte sammeln: https://riva.example')
            ->assertSee('1 Kontakte')
            ->assertSee('Partie 1')
            ->assertSee('1 / 10 Firmen mit Produkten', false);
    }

    public function test_quota_failures_never_close_a_company_and_pause_search(): void
    {
        $svc = app(\App\Services\CompanyDiscovery::class);
        $source = \App\Models\CrawlSource::create(['name' => 'Filtox (Partie 3)', 'kind' => 'domain', 'url' => 'https://filtox.example']);
        $batch = DiscoveryBatch::create(['number' => 3, 'status' => 'crawling']);
        $company = CompanyCandidate::create(['domain' => 'filtox.example', 'name' => 'Filtox', 'status' => 'crawling',
            'discovery_batch_id' => $batch->id, 'crawl_source_id' => $source->id]);
        \App\Models\CrawlJob::create(['crawl_source_id' => $source->id, 'status' => 'failed', 'finished_at' => now()->subHour(),
            'command' => ['discover', '--brand', 'Filtox', '--domain', 'https://filtox.example'],
            'log' => "HTTPError: 402 Client Error: Payment Required for url: https://api.firecrawl.dev/v1/search"]);

        $this->assertSame('crawling', $svc->progress($company->fresh()));
        $this->assertSame('crawling', $company->fresh()->status);
        $this->assertSame(1, \App\Models\CrawlJob::where('crawl_source_id', $source->id)->where('status', 'queued')->count());

        $search = \App\Models\CrawlJob::create(['status' => 'failed', 'finished_at' => now(), 'command' => ['discover-brands', '--query', 'x'],
            'log' => 'Brave: 402 Payment Required: Prepaid credit balance is insufficient']);
        $svc->afterJob($search);
        $this->assertNotNull(\App\Services\CompanyDiscovery::searchBlocked());
        $this->assertStringStartsWith('search paused', (string) $svc->keepSearching());

        $this->actingAs(User::factory()->create(['is_admin' => true]));
        $svc->afterJob(\App\Models\CrawlJob::create(['status' => 'done', 'finished_at' => now(), 'command' => ['vet-companies', '--domains', 'a.example'],
            'log' => '429/402: Your prepayment credits are depleted']));
        $this->get('/admin/agent-live')->assertOk()->assertSee('Suche pausiert')->assertSee('KI (Gemini) nicht verfügbar');
    }
}
