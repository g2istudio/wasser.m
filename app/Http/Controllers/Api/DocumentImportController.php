<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\CrawlJob;
use App\Models\Product;
use App\Support\ProductDocuments;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Manufacturer PDFs: names the products to check and stores what the agent found (signed like the import API). */
class DocumentImportController extends Controller
{
    /** Products whose documents were never read; read again after half a year. */
    public function targets(Request $request): JsonResponse
    {
        $data = $request->validate(['limit' => ['nullable', 'integer', 'min:1', 'max:100'], 'slug' => ['nullable', 'string', 'max:255']]);
        $query = Product::with('brand:id,name');
        if (! empty($data['slug'])) {
            $query->where('slug', $data['slug'])->where('source_url', 'like', 'http%');
        } else {
            $query = self::due($query);
            // a site that is being crawled right now is left alone
            $busy = CrawlJob::where('status', 'running')->whereNotNull('crawl_source_id')->with('source:id,brand_id')->get()
                ->pluck('source.brand_id')->filter()->all();
            $query->when($busy, fn ($q) => $q->whereNotIn('brand_id', $busy));
        }
        $targets = $query->orderBy('documents_checked_at')->orderBy('id')
            ->limit($data['limit'] ?? 20)->get()
            ->map(fn (Product $p) => ['id' => $p->id, 'slug' => $p->slug, 'brand' => $p->brand_name, 'model' => $p->name, 'source_url' => $p->source_url]);

        return response()->json(['ok' => true, 'targets' => $targets->values()]);
    }

    /**
     * Only cards in review: links and values are checked together with the card before it goes live.
     * A public product gets its documents by hand (documents --slug), so nothing unchecked appears on the site.
     */
    public static function due($query)
    {
        return $query->where('status', Product::STATUS_REVIEW)->where('source_url', 'like', 'http%')
            ->where(fn ($q) => $q->whereNull('documents_checked_at')->orWhere('documents_checked_at', '<', now()->subDays(180)));
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'product_id' => ['required', 'integer'],
            'error' => ['nullable', 'string', 'max:500'],
            'documents' => ['present', 'array', 'max:12'],
            'documents.*.url' => ['required', 'string', 'max:2048', 'regex:#^https?://#i'],
            'documents.*.title' => ['nullable', 'string', 'max:200'],
            'documents.*.type' => ['required', Rule::in(array_keys(ProductDocuments::TYPES))],
            'documents.*.language' => ['nullable', 'string', 'max:8'],
            'documents.*.pages' => ['nullable', 'integer'],
            'documents.*.facts' => ['nullable', 'array', 'max:40'],
            'documents.*.facts.*.field' => ['required', Rule::in(array_keys(ProductDocuments::FACTS))],
            'documents.*.facts.*.value' => ['required', 'string', 'max:200'],
            'documents.*.facts.*.quote' => ['nullable', 'string', 'max:300'],
        ]);
        $product = Product::findOrFail($data['product_id']);
        if (! empty($data['error'])) {
            // the page did not answer: keep what is there and try again in a week
            Product::whereKey($product->id)->toBase()->update(['documents_checked_at' => now()->subDays(173)]);

            return response()->json(['ok' => true, 'action' => 'retry_later']);
        }
        $changed = ($product->documents ?: []) != $data['documents'];  // MySQL reorders JSON keys: compare loosely
        $product->documents_checked_at = now();
        if ($changed) {
            $product->documents = $data['documents'] ?: null;
        }
        // "checked, nothing new" is no change of the page: the sitemap date stays
        $product->timestamps = $changed;
        $product->save();

        return response()->json(['ok' => true, 'action' => $changed ? 'updated' : 'unchanged', 'documents' => count($data['documents'])]);
    }
}
