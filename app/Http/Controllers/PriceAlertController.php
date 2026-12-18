<?php

namespace App\Http\Controllers;

use App\Mail\PriceAlertConfirm;
use App\Models\PriceAlert;
use App\Models\Product;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

class PriceAlertController extends Controller
{
    public function store(Request $request)
    {
        if ($request->filled('website')) {
            return response()->json(['ok' => true]);
        }
        $data = $request->validate([
            'product' => ['required', 'string', 'max:191'],
            'email' => ['required', 'email:rfc', 'max:191'],
            'target_price' => ['nullable', 'numeric', 'min:1'],
            'locale' => ['nullable', 'in:de,en'],
        ]);
        $product = Product::published()->where('slug', $data['product'])->firstOrFail();
        $alert = PriceAlert::firstOrNew(['product_id' => $product->id, 'email' => mb_strtolower($data['email'])]);
        $alert->fill([
            'target_price' => $data['target_price'] ?? null,
            'price_at_signup' => $product->price,
            'locale' => $data['locale'] ?? 'de',
            'token' => $alert->token ?: Str::random(48),
            'notified_at' => null,
        ])->save();
        if (! $alert->confirmed_at) {
            Mail::to($alert->email)->send(new PriceAlertConfirm($alert->load('product')));
        }

        return response()->json(['ok' => true, 'confirmed' => (bool) $alert->confirmed_at]);
    }

    public function confirm(string $token)
    {
        $alert = PriceAlert::where('token', $token)->with('product')->firstOrFail();
        $alert->update(['confirmed_at' => $alert->confirmed_at ?? now()]);

        return view('tools.message', [
            'title' => 'Preisalarm aktiviert',
            'text' => 'Wir benachrichtigen Sie, sobald der Preis von '.$alert->product->fullName().' sinkt.',
            'link' => '/products/'.$alert->product->slug,
        ]);
    }

    public function unsubscribe(string $token)
    {
        PriceAlert::where('token', $token)->delete();

        return view('tools.message', ['title' => 'Abgemeldet', 'text' => 'Der Preisalarm wurde gelöscht.', 'link' => '/']);
    }
}
