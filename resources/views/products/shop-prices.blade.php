{{-- Prices read from shops by exact article number; a series lists one row per size. --}}
@php($offers = collect(is_array($product->extra['shop_prices'] ?? null) ? $product->extra['shop_prices'] : [])->filter(fn ($o) => is_array($o) && is_numeric($o['price_eur'] ?? null) && $o['price_eur'] > 0 && preg_match('#^https?://#i', $o['url'] ?? ''))->sortBy('price_eur'))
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
<tr><td>{{ filled($o['variant'] ?? null) ? $o['variant'] : ($o['shop'] ?? parse_url($o['url'], PHP_URL_HOST)) }}@if (filled($o['article'] ?? null))<small> · <span data-de="Art.-Nr." data-en="Item no.">Art.-Nr.</span> {{ $o['article'] }}</small>@endif</td><td><b>{{ number_format((float) $o['price_eur'], 2, ',', '.') }} €</b> · <a href="{{ $o['url'] }}" rel="nofollow noopener" target="_blank">{{ $o['shop'] ?? parse_url($o['url'], PHP_URL_HOST) }}</a>@if (strtotime($o['checked_at'] ?? ''))<small> · <span data-de="Stand" data-en="as of">Stand</span> {{ date('d.m.Y', strtotime($o['checked_at'])) }}</small>@endif</td></tr>
@endforeach
</table>
<p class="wm-note" data-de="Preise inkl. MwSt., zzgl. Versand. Im Shop können sie sich inzwischen geändert haben." data-en="Prices include VAT, plus shipping. They may have changed in the shop since.">Preise inkl. MwSt., zzgl. Versand. Im Shop können sie sich inzwischen geändert haben.</p>
</section>
@endif
