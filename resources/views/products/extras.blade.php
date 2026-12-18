{{-- Data-driven blocks appended to every product page (legacy or template). --}}
@php($tco = $product->tco())
<div class="container product-extras">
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
<tr><td>{{ $f->name }}@if ($f->model_number) <small>({{ $f->model_number }})</small>@endif</td><td>@if ($f->lifetime_months){{ rtrim(rtrim(number_format($f->lifetime_months, 1, ',', ''), '0'), ',') }} <span data-de="Monate" data-en="months">Monate</span>@endif @if ($f->price) · {{ number_format($f->price, 2, ',', '.') }} €@endif</td></tr>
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
</div>
