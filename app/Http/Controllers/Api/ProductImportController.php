<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ImportRequest;
use App\Models\Product;
use App\Services\AgentProductImporter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ProductImportController extends Controller
{
    public function store(Request $request, AgentProductImporter $importer): JsonResponse
    {
        $key = (string) $request->header('Idempotency-Key');
        $card = json_decode($request->getContent(), true);
        if (! is_array($card)) {
            return response()->json(['ok' => false, 'error' => 'Body must be a JSON object'], 422);
        }

        // Same Idempotency-Key = same card version: replay the stored answer.
        if ($previous = ImportRequest::where('idempotency_key', $key)->first()) {
            return response()->json(($previous->response ?? []) + ['replayed' => true], $previous->response_status ?? 200);
        }

        try {
            [$product, $created] = DB::transaction(function () use ($importer, $card) {
                return $importer->import($card, config('wasser.import_api.default_status') === Product::STATUS_PUBLISHED
                    ? Product::STATUS_PUBLISHED : Product::STATUS_REVIEW);
            });
            app(\App\Services\FilterMatcher::class)->matchBrand($product->brand_id);
            app(\App\Services\CompanyDiscovery::class)->productArrived($product->brand_id);
            $status = $created ? 201 : 200;
            $body = [
                'ok' => true,
                'action' => $created ? 'created' : 'updated',
                'product_id' => $product->id,
                'slug' => $product->slug,
                'publication_status' => $product->status,
                'url' => $product->status === Product::STATUS_PUBLISHED ? $product->url() : null,
                'draft_id' => $importer->lastDraft?->id,
                'changes_pending_review' => array_keys($importer->lastDraft?->changes ?? []),
            ];
        } catch (\InvalidArgumentException $e) {
            [$status, $body, $product] = [422, ['ok' => false, 'error' => $e->getMessage()], null];
        }

        ImportRequest::create([
            'idempotency_key' => $key,
            'nonce' => (string) $request->header('X-Wasser-Nonce'),
            'canonical_product_id' => $card['canonical_product_id'] ?? null,
            'card_version' => $card['schema_version'] ?? null,
            'product_id' => $product?->id,
            'payload' => $card,
            'response' => $body,
            'response_status' => $status,
        ]);

        return response()->json($body, $status);
    }
}
