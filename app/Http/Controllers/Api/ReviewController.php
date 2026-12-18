<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Models\Review;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Public review submission from the product pages; reviews wait for moderation. */
class ReviewController extends Controller
{
    /** Approved reviews of one product, in the shape assets/app.js renders. */
    public function index(Request $request): JsonResponse
    {
        $id = (string) $request->query('product_id');
        $product = Product::published()->where(fn ($q) => $q->where('legacy_id', $id)->orWhere('slug', $id))->first();
        $data = $product ? $product->reviews()->approved()->whereNotNull('body')->latest()->limit(100)->get()->map(fn (Review $r) => [
            'name' => $r->author,
            'rating' => $r->rating,
            'scores' => $r->scores ?? (object) [],
            'comment' => $r->body,
            'pros' => $r->pros ?? [],
            'cons' => $r->cons ?? [],
            'helpful' => $r->helpful,
            'verified' => $r->verified,
            'date' => $r->created_at?->toIso8601String(),
        ]) : [];

        return response()->json(['data' => $data])->header('Cache-Control', 'public, max-age=60');
    }

    public function store(Request $request): JsonResponse
    {
        // Honeypot: real visitors never fill the hidden "website" field.
        if ($request->filled('website')) {
            return response()->json(['ok' => true, 'status' => 'pending'], 202);
        }

        $data = $request->validate([
            'product_id' => ['required', 'string', 'max:191'],
            'name' => ['nullable', 'string', 'max:60'],
            'rating' => ['required', 'integer', 'between:1,5'],
            'comment' => ['required', 'string', 'min:10', 'max:1200'],
            'scores' => ['nullable', 'array'],
            'scores.*' => ['nullable', 'integer', 'between:1,5'],
            'pros' => ['nullable', 'array', 'max:10'],
            'pros.*' => ['string', 'max:200'],
            'cons' => ['nullable', 'array', 'max:10'],
            'cons.*' => ['string', 'max:200'],
            'locale' => ['nullable', 'in:de,en'],
        ]);

        $product = Product::published()
            ->where(fn ($q) => $q->where('legacy_id', $data['product_id'])->orWhere('slug', $data['product_id']))
            ->first();
        if (! $product) {
            return response()->json(['ok' => false, 'error' => 'Unknown product'], 404);
        }

        $review = Review::create([
            'product_id' => $product->id,
            'author' => $data['name'] ?: 'Anonym',
            'locale' => $data['locale'] ?? null,
            'rating' => $data['rating'],
            'body' => $data['comment'],
            'scores' => $data['scores'] ?? null,
            'pros' => $data['pros'] ?? null,
            'cons' => $data['cons'] ?? null,
            'status' => 'pending',
            'ip_hash' => hash('sha256', $request->ip().config('app.key')),
        ]);

        return response()->json(['ok' => true, 'id' => $review->id, 'status' => 'pending'], 201);
    }
}
