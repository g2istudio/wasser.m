{{-- Prices read from shops by exact article number; a series lists one row per size. --}}
@php($offers = collect(is_array($product->extra['shop_prices'] ?? null) ? $product->extra['shop_prices'] : [])->filter(fn ($o) => is_array($o))->map(fn ($o) => isset($o['price_eur']) ? ['price' => $o['price_eur'], 'currency' => 'EUR'] + $o : $o)->filter(fn ($o) => is_numeric($o['price'] ?? null) && $o['price'] > 0 && preg_match('#^https?://#i', $o['url'] ?? ''))->sortBy('price'))
@if ($offers->isNotEmpty())
@php($sizes = $offers->contains(fn ($o) => filled($o['variant'] ?? null)))
<section class="wm-panel" id="shop-preise">
@if ($sizes)
<h2 data-de="Preise nach Ausführung" data-en="Prices by version">Preise nach Ausführung</h2>
@else
<h2 data-de="Preis im Shop" data-en="Shop price">Preis im Shop</h2>
@endif
<table class="spec-table">
@foreach ($offers as $o)
<tr><td>{{ filled($o['variant'] ?? null) ? $o['variant'] : ($o['shop'] ?? parse_url($o['url'], PHP_URL_HOST)) }}@if (filled($o['article'] ?? null))<small> · <span data-de="Art.-Nr." data-en="Item no.">Art.-Nr.</span> {{ $o['article'] }}</small>@endif</td><td><b>{{ number_format((float) $o['price'], 2, ',', '.') }} {{ \App\Models\Product::currencySymbol($o['currency'] ?? 'EUR') }}</b> · <a href="{{ $o['url'] }}" rel="nofollow noopener" target="_blank">{{ $o['shop'] ?? parse_url($o['url'], PHP_URL_HOST) }}</a>@if (strtotime($o['checked_at'] ?? ''))<small> · <span data-de="Stand" data-en="as of">Stand</span> {{ date('d.m.Y', strtotime($o['checked_at'])) }}</small>@endif</td></tr>
@endforeach
</table>
@if ($offers->contains(fn ($o) => ($o['vat'] ?? null) === 'unclear'))
<p class="wm-note" data-de="Zuzüglich Versand. Ob die MwSt. enthalten ist, gibt der Anbieter nicht an. Die Preise können sich inzwischen geändert haben." data-en="Plus shipping. The seller does not state whether VAT is included. Prices may have changed since.">Zuzüglich Versand. Ob die MwSt. enthalten ist, gibt der Anbieter nicht an. Die Preise können sich inzwischen geändert haben.</p>
@else
<p class="wm-note" data-de="Preise inkl. MwSt., zzgl. Versand. Im Shop können sie sich inzwischen geändert haben." data-en="Prices include VAT, plus shipping. They may have changed in the shop since.">Preise inkl. MwSt., zzgl. Versand. Im Shop können sie sich inzwischen geändert haben.</p>
@endif
</section>
@endif
