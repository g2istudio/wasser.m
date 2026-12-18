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
    private function send(array $card, string $idempotencyKey, ?string $secret = 'secret', ?int $ts = null)
    {
        $body = json_encode($card, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $ts = (string) ($ts ?? time());
        $nonce = (string) Str::uuid();
        $sig = hash_hmac('sha256', "{$ts}\n{$nonce}\n{$idempotencyKey}\n".hash('sha256', $body), $secret);

        return $this->call('POST', '/api/imports/products', [], [], [], [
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

    public function test_bad_signature_and_stale_timestamp_are_rejected(): void
    {
        $this->send($this->card(), 'k1', 'wrong')->assertStatus(401);
        $this->send($this->card(), 'k2', 'secret', time() - 3600)->assertStatus(401);
        $this->assertSame(0, Product::count());
    }
}
