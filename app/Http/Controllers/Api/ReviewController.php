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
            'id' => $r->id,
            'name' => $r->isExternal() ? null : $r->author,
            'rating' => $r->rating,
            'scores' => $r->scores ?? (object) [],
            'comment' => $r->body,
            'comment_en' => $r->body_en,
            // where it comes from (name, link) stays in the admin panel; visitors only learn that it is from another site
            'source' => $r->isExternal() ? ['photo_credit' => $r->photo_credit,
                'title' => $r->original_body ? $r->title : null, 'original' => $r->original_body, 'locale' => $r->original_locale] : null,
            'pros' => $r->pros ?? [],
            'cons' => $r->cons ?? [],
            'helpful' => $r->helpful,
            'verified' => $r->verified,
            'photos' => $r->photoUrls(),
            'reply' => $r->brand_reply ? ['text' => $r->brand_reply, 'author' => $r->brand_reply_author ?: $product->brand_name, 'date' => $r->brand_reply_at?->toIso8601String()] : null,
            'date' => ($r->isExternal() ? $r->source_date : $r->created_at)?->toIso8601String(),
        ]) : [];

        // the rating of the page comes from here, because the product list in the browser may be some minutes old
        $stars = $product?->reviews()->approved()->whereNotNull('rating');

        return response()->json(['data' => $data, 'rating' => [
            'average' => round((float) $stars?->avg('rating'), 2),
            'count' => (int) $stars?->count(),
            'external' => (int) $stars?->whereNotNull('source_url')->count(),
        ]])->header('Cache-Control', 'public, max-age=60');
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
            'purchase_note' => ['nullable', 'string', 'max:191'],
            'photos' => ['nullable', 'array', 'max:3'],
            'photos.*' => ['image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
        ]);

        $product = Product::published()
            ->where(fn ($q) => $q->where('legacy_id', $data['product_id'])->orWhere('slug', $data['product_id']))
            ->first();
        if (! $product) {
            return response()->json(['ok' => false, 'error' => 'Unknown product'], 404);
        }

        $review = Review::create([
            'product_id' => $product->id,
            'author' => ($data['name'] ?? null) ?: 'Anonym',
            'locale' => $data['locale'] ?? null,
            'rating' => $data['rating'],
            'body' => $data['comment'],
            'scores' => isset($data['scores']) ? array_map('intval', array_filter($data['scores'])) : null,
            'pros' => $data['pros'] ?? null,
            'cons' => $data['cons'] ?? null,
            'status' => 'pending',
            'purchase_note' => $data['purchase_note'] ?? null,
            'ip_hash' => hash('sha256', $request->ip().config('app.key')),
        ]);
        if ($request->hasFile('photos')) {
            $review->update(['photos' => collect($request->file('photos'))
                ->map(fn ($file) => $file->store('reviews/'.$review->id, 'public'))->all()]);
        }

        return response()->json(['ok' => true, 'id' => $review->id, 'status' => 'pending'], 201);
    }

    /** One "helpful" vote per visitor and review. */
    public function helpful(Request $request, Review $review): JsonResponse
    {
        abort_unless($review->status === 'approved', 404);
        $voter = hash('sha256', $request->ip().'|'.$request->userAgent().'|'.config('app.key'));
        $vote = $review->votes()->firstOrCreate(['voter_hash' => $voter]);
        if ($vote->wasRecentlyCreated) {
            $review->increment('helpful');
        }

        return response()->json(['ok' => true, 'helpful' => $review->fresh()->helpful, 'counted' => $vote->wasRecentlyCreated]);
    }
}
