<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Brand;
use App\Services\FilterMatcher;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class FilterImportController extends Controller
{
    public function store(Request $request, FilterMatcher $matcher): JsonResponse
    {
        if (is_numeric($request->input('model_number'))) {
            $request->merge(['model_number' => (string) $request->input('model_number')]);
        }
        $data = $request->validate([
            'brand' => ['required', 'string', 'max:255'],
            'name' => ['required', 'string', 'max:500'],
            'url' => ['required', 'url', 'max:2048'],
            'model_number' => ['nullable', 'string', 'max:255'],
            'price' => ['nullable', 'numeric'],
            'currency' => ['nullable', 'string', 'max:3'],
            'lifetime_months' => ['nullable', 'numeric'],
            'image' => ['nullable', 'string', 'max:2048'],
            'text' => ['nullable', 'string'],
        ]);
        $brand = Brand::where('slug', \Illuminate\Support\Str::slug($data['brand']))
            ->orWhereRaw('LOWER(name) = ?', [mb_strtolower($data['brand'])])->first();
        if (! $brand) {
            return response()->json(['ok' => false, 'error' => 'unknown brand'], 422);
        }
        $offer = $matcher->store($brand, $data);

        return response()->json(['ok' => true, 'offer_id' => $offer->id, 'matched_products' => $offer->matched_products]);
    }
}
