<?php

namespace Tests\Feature;

use App\Models\Product;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class AgentImportApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['wasser.import_api.key' => 'key', 'wasser.import_api.secret' => 'secret', 'wasser.import_api.default_status' => 'review']);
    }

    /** Same signing scheme as scripts/agent-runtime/sources/wasser_market_api.py */
    private function send(array $card, string $idempotencyKey, ?string $secret = 'secret', ?int $ts = null, string $path = '/api/imports/products')
    {
        $body = json_encode($card, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $ts = (string) ($ts ?? time());
        $nonce = (string) Str::uuid();
        $sig = hash_hmac('sha256', "{$ts}\n{$nonce}\n{$idempotencyKey}\n".hash('sha256', $body), $secret);

        return $this->call('POST', $path, [], [], [], [
            'CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json',
            'HTTP_AUTHORIZATION' => 'Bearer key', 'HTTP_IDEMPOTENCY_KEY' => $idempotencyKey,
            'HTTP_X_WASSER_TIMESTAMP' => $ts, 'HTTP_X_WASSER_NONCE' => $nonce,
            'HTTP_X_WASSER_SIGNATURE' => 'sha256='.$sig,
        ], $body);
    }

    private function card(): array
    {
        return [
            'canonical_product_id' => 'acme:ro-500', 'schema_version' => '2', 'taxonomy' => 'RO/UNDER_SINK_RO',
            'identity' => ['brand' => ['value' => 'Acme Water'], 'model' => ['value' => 'RO 500']],
            'performance' => ['rated_capacity_gpd' => ['value' => 500, 'unit' => 'GPD'], 'feed_tds_max' => ['value' => null]],
            'commercial' => ['current_price' => ['value' => 899], 'currency' => ['value' => 'EUR']],
            'sources' => ['manufacturer_url' => 'https://acme.example/ro-500'],
        ];
    }

    public function test_signed_card_creates_product_in_review_and_is_idempotent(): void
    {
        $this->send($this->card(), 'acme:ro-500:2')->assertCreated()
            ->assertJson(['ok' => true, 'action' => 'created', 'slug' => 'acme-water-ro-500', 'publication_status' => 'review']);

        $product = Product::where('slug', 'acme-water-ro-500')->firstOrFail();
        $this->assertSame('500 GPD', $product->specs['rated_capacity_gpd']);
        $this->assertArrayNotHasKey('feed_tds_max', $product->specs);
        $this->assertEquals(899, $product->price);
        $this->assertSame('Acme Water', $product->brand->name);

        $this->send($this->card(), 'acme:ro-500:2')->assertCreated()->assertJson(['replayed' => true]);
        $this->assertSame(1, Product::where('slug', 'acme-water-ro-500')->count());
    }

    public function test_certificates_and_filter_lifetimes_come_from_unmapped_attributes(): void
    {
        $card = $this->card() + ['unmapped_attributes' => [
            ['original_name' => 'Zertifizierungen', 'value' => 'NSF/ANSI 58 und 372', 'source_url' => 'https://acme.example/ro-500'],
            ['original_name' => 'lebensdauer des filters', 'value' => 'G5P700-CF 6 Mths G5P700-RO 24 Mths'],
            ['original_name' => 'Farbe', 'value' => 'weiß'],
        ]];
        $this->send($card, 'acme:ro-500:unmapped')->assertCreated();

        $product = Product::where('slug', 'acme-water-ro-500')->firstOrFail();
        $names = array_column($product->certificates(), 'name');
        $this->assertContains('NSF/ANSI 58', $names);
        $this->assertContains('NSF/ANSI 372', $names);
        $this->assertSame(['G5P700-CF' => 6.0, 'G5P700-RO' => 24.0], $product->replacementFilters()->orderBy('lifetime_months')->pluck('lifetime_months', 'name')->all());
    }

    public function test_bad_signature_and_stale_timestamp_are_rejected(): void
    {
        $this->send($this->card(), 'k1', 'wrong')->assertStatus(401);
        $this->send($this->card(), 'k2', 'secret', time() - 3600)->assertStatus(401);
        $this->assertSame(0, Product::count());
    }

    public function test_changes_to_published_products_become_drafts_but_prices_apply(): void
    {
        $this->send($this->card(), 'v1')->assertCreated();
        $product = Product::where('slug', 'acme-water-ro-500')->first();
        $product->update(['status' => 'published']);

        $card = $this->card();
        $card['commercial']['current_price']['value'] = 799;
        $card['performance']['rated_capacity_gpd']['value'] = 600;
        $this->send($card, 'v2')->assertOk()->assertJson(['changes_pending_review' => ['specs']]);

        $product->refresh();
        $this->assertEquals(799, $product->price);
        $this->assertSame('500 GPD', $product->specs['rated_capacity_gpd']);
        $this->assertSame([899.0, 799.0], $product->priceHistory()->pluck('price')->all());

        $draft = $product->drafts()->where('status', 'pending')->firstOrFail();
        $draft->apply();
        $this->assertSame('600 GPD', $product->fresh()->specs['rated_capacity_gpd']);
    }

    public function test_agent_worker_claims_and_reports_jobs(): void
    {
        $brand = \App\Models\Brand::create(['name' => 'Acme', 'slug' => 'acme', 'website' => 'https://acme.example']);
        $source = \App\Models\CrawlSource::create(['brand_id' => $brand->id, 'name' => 'Acme', 'kind' => 'domain', 'url' => 'https://acme.example', 'frequency_hours' => 24]);
        $this->artisan('wasser:schedule-crawls')->assertSuccessful();
        $this->assertSame(1, \App\Models\CrawlJob::where('status', 'queued')->count());

        $job = $this->send([], 'claim-1', path: '/api/agent/jobs/claim')->assertOk()->json('job');
        $this->assertNotNull($job);
        $this->assertNull($this->send([], 'claim-2', path: '/api/agent/jobs/claim')->assertOk()->json('job'));

        $this->send(['status' => 'done', 'log' => 'ok', 'stats' => ['found' => 3]], 'report-1', path: '/api/agent/jobs/'.$job['id'].'/report')->assertOk();
        $this->assertSame('done', $source->fresh()->last_status);
        $this->send([], 'claim-3', 'wrong', path: '/api/agent/jobs/claim')->assertUnauthorized();
    }
}
