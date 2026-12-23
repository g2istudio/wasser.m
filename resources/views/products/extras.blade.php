{{-- Data-driven blocks appended to every product page (legacy or template). --}}
@php($tco = $product->tco())
<div class="container product-extras">
@php($history = $product->priceHistory()->orderBy('recorded_at')->get(['price', 'recorded_at']))
@if ($product->price)
<section class="wm-panel" id="preis">
<h2 data-de="Preisverlauf &amp; Preisalarm" data-en="Price history &amp; price alert">Preisverlauf &amp; Preisalarm</h2>
@if ($history->count() >= 2)
@php($min = (float) $history->min('price'))
@php($max = (float) $history->max('price'))
@php($span = max($max - $min, 1))
@php($n = $history->count() - 1)
@php($points = $history->values()->map(fn ($h, $i) => round($i / $n * 600, 1).','.round(110 - ((float) $h->price - $min) / $span * 100, 1))->implode(' '))
<svg class="price-chart" viewBox="0 0 600 120" preserveAspectRatio="none" role="img" aria-label="Preisverlauf"><polyline fill="none" stroke="currentColor" stroke-width="2" vector-effect="non-scaling-stroke" points="{{ $points }}"/></svg>
<p class="price-stats"><span data-de="Tiefstpreis" data-en="Lowest">Tiefstpreis</span>: <b>{{ $product->money($min) }}</b> · <span data-de="Höchstpreis" data-en="Highest">Höchstpreis</span>: <b>{{ $product->money($max) }}</b> · <span data-de="seit" data-en="since">seit</span> {{ $history->first()->recorded_at->format('d.m.Y') }}</p>
@else
<p class="price-stats"><span data-de="Aktueller Preis" data-en="Current price">Aktueller Preis</span>: <b>{{ $product->money($product->price) }}</b>@if ($product->extra['price_excl_vat'] ?? false) <span data-de="zzgl. MwSt." data-en="excl. VAT">zzgl. MwSt.</span>@endif. <span data-de="Wir erfassen den Preis ab jetzt regelmäßig." data-en="We track the price regularly from now on.">Wir erfassen den Preis ab jetzt regelmäßig.</span></p>
@endif
<form class="price-alert-form" data-product="{{ $product->slug }}">
<label><span data-de="E-Mail" data-en="Email">E-Mail</span><input type="email" name="email" required autocomplete="email"></label>
<label><span data-de="Wunschpreis (optional)" data-en="Target price (optional)">Wunschpreis (optional)</span><input type="number" name="target_price" min="1" step="1" placeholder="{{ (int) $product->price }}"></label>
<input type="text" name="website" tabindex="-1" autocomplete="off" class="hp" aria-hidden="true">
<button class="btn small" type="submit" data-de="Preisalarm aktivieren" data-en="Activate price alert">Preisalarm aktivieren</button>
<p class="price-alert-msg" role="status"></p>
</form>
</section>
@endif
@if ($tco || $product->replacementFilters->isNotEmpty())
<section class="wm-panel" id="kosten">
<h2 data-de="Gesamtkosten über {{ $tco['years'] ?? 5 }} Jahre" data-en="Total cost over {{ $tco['years'] ?? 5 }} years">Gesamtkosten über {{ $tco['years'] ?? 5 }} Jahre</h2>
@if ($tco)
<div class="tco-result">
<div class="tco-figure"><b>{{ $tco['total5y_label'] }}</b><span data-de="Gesamtkosten inkl. Filter, Wasser, Strom" data-en="Total incl. filters, water, power">Gesamtkosten inkl. Filter, Wasser, Strom</span></div>
<div class="tco-figure"><b>{{ $tco['per_liter_label'] }}</b><span data-de="pro Liter (10 l/Tag)" data-en="per liter (10 l/day)">pro Liter (10 l/Tag)</span></div>
</div>
@endif
@if ($product->replacementFilters->isNotEmpty())
<h3 data-de="Ersatzfilter" data-en="Replacement filters">Ersatzfilter</h3>
<table class="spec-table">
@foreach ($product->replacementFilters as $f)
<tr><td>{{ $f->name }}@if ($f->model_number) <small>({{ $f->model_number }})</small>@endif</td><td>@if ($f->lifetime_months){{ rtrim(rtrim(number_format($f->lifetime_months, 1, ',', ''), '0'), ',') }} <span data-de="Monate" data-en="months">Monate</span>@endif @if ($f->price) · {{ number_format((float) $f->price, 2, ',', '.') }} {{ \App\Models\Product::currencySymbol($f->currency ?: $product->currency) }}@endif</td></tr>
@endforeach
</table>
@endif
<p><a class="btn small" href="/kostenrechner?product={{ $product->slug }}" data-de="Mit eigenen Werten berechnen" data-en="Calculate with your own values">Mit eigenen Werten berechnen</a></p>
</section>
@else
<section class="wm-panel" id="kosten">
<h2 data-de="Was kostet der Betrieb?" data-en="What does it cost to run?">Was kostet der Betrieb?</h2>
<p data-de="Für dieses Gerät liegen noch keine Ersatzfilterpreise vor. Mit dem Kostenrechner können Sie die Gesamtkosten selbst abschätzen." data-en="Replacement filter prices for this device are not available yet. Use the cost calculator to estimate the total cost yourself.">Für dieses Gerät liegen noch keine Ersatzfilterpreise vor. Mit dem Kostenrechner können Sie die Gesamtkosten selbst abschätzen.</p>
<p><a class="btn small" href="/kostenrechner?product={{ $product->slug }}" data-de="Zum Kostenrechner" data-en="Open cost calculator">Zum Kostenrechner</a> <button class="btn small" type="button" data-compare="{{ $product->compareCard()['id'] }}" data-de="+ Zum Vergleich" data-en="+ Add to compare">+ Zum Vergleich</button></p>
</section>
@endif
@include('products.documents')
@php($certs = $product->certificates())
@php($labs = $product->labResults())
<section class="wm-panel" id="zertifikate">
<h2 data-de="Zertifikate &amp; Prüfberichte" data-en="Certificates &amp; test reports">Zertifikate &amp; Prüfberichte</h2>
@if ($certs)
<ul class="cert-list">
@foreach ($certs as $c)
<li><b>{{ $c['name'] }}</b>@if ($c['issuer']) · {{ $c['issuer'] }}@endif
<small>@if ($c['origin'] === 'curated')<span data-de="geprüft von WASSER.MARKET" data-en="verified by WASSER.MARKET">geprüft von WASSER.MARKET</span>@else<span data-de="Herstellerangabe" data-en="manufacturer claim">Herstellerangabe</span>@endif @if ($c['url']) · <a href="{{ $c['url'] }}" rel="nofollow noopener" target="_blank" data-de="Quelle" data-en="Source">Quelle</a>@endif</small></li>
@endforeach
</ul>
@else
<p class="meta" data-de="Für dieses Gerät sind uns keine unabhängigen Zertifikate bekannt. Fragen Sie beim Hersteller nach NSF/ANSI 58 (Umkehrosmose), 42/53 (Aktivkohle) oder DVGW." data-en="We know of no independent certificates for this device. Ask the manufacturer for NSF/ANSI 58 (reverse osmosis), 42/53 (carbon) or DVGW.">Für dieses Gerät sind uns keine unabhängigen Zertifikate bekannt. Fragen Sie beim Hersteller nach NSF/ANSI 58 (Umkehrosmose), 42/53 (Aktivkohle) oder DVGW.</p>
@endif
@if ($labs)
<h3 data-de="Laborwerte" data-en="Lab results">Laborwerte</h3>
<table class="spec-table">
@foreach ($labs as $l)
<tr><td>{{ $l['parameter'] }}</td><td>{{ $l['result'] }}@if (! empty($l['lab']) || ! empty($l['url']))<small> · {{ $l['lab'] ?? '' }}@if (! empty($l['date'])) {{ $l['date'] }}@endif @if (! empty($l['url']))<a href="{{ $l['url'] }}" rel="nofollow noopener" target="_blank" data-de="Quelle" data-en="Source">Quelle</a>@endif</small>@endif</td></tr>
@endforeach
</table>
@endif
</section>
@php($pairs = \App\Http\Controllers\VersusController::pairsFor($product, 4))
@if ($pairs->isNotEmpty())
<section class="wm-panel" id="vergleiche">
<h2 data-de="Häufige Vergleiche" data-en="Popular comparisons">Häufige Vergleiche</h2>
<ul class="versus-links">
@foreach ($pairs as $pair)
@php($other = \App\Models\Product::where('slug', collect(explode('-vs-', $pair))->first(fn ($s) => $s !== $product->slug))->first())
@if ($other)<li><a href="/vergleich/{{ $pair }}">{{ $product->fullName() }} vs. {{ $other->fullName() }}</a></li>@endif
@endforeach
</ul>
</section>
@endif
<section class="wm-panel" id="einbau">
<h2 data-de="Einbau &amp; Wartung vom Fachbetrieb" data-en="Installation &amp; maintenance by a professional">Einbau &amp; Wartung vom Fachbetrieb</h2>
<p data-de="Finden Sie einen Fachbetrieb in Ihrer Nähe, der dieses Gerät installiert und den Filterwechsel übernimmt." data-en="Find a local professional who installs this device and takes care of filter changes.">Finden Sie einen Fachbetrieb in Ihrer Nähe, der dieses Gerät installiert und den Filterwechsel übernimmt.</p>
<p><a class="btn small" href="/professionals?product={{ $product->slug }}#anfrage" data-de="Angebot für Einbau anfragen" data-en="Request an installation quote">Angebot für Einbau anfragen</a></p>
</section>
</div>
