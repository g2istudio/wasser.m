{{-- Replacement filters, spare parts, cost, reduction and suitability of a product. --}}
@php($category = $product->category?->slug)
@php($filters = $product->replacementFilters->sortByDesc(fn ($f) => $f->isCounted())->values())
@php($parts = $product->spareParts)
@php($tco = $product->tco())
@php($running = \App\Support\Tco::running($product))
@php($eur = fn ($v) => \App\Support\Tco::eur((float) $v, 0))
@php($checked = $filters->concat($parts)->max('checked_at'))
@if ($category !== 'components' || $filters->isNotEmpty() || $parts->isNotEmpty())
<section class="wm-panel" id="ersatzfilter">
<h2 data-de="Wechselfilter &amp; Ersatzteile" data-en="Replacement filters &amp; spare parts">Wechselfilter &amp; Ersatzteile</h2>
@if ($filters->isNotEmpty())
<h3 data-de="Passende Filter" data-en="Matching filters">Passende Filter</h3>
<ul class="care-list">
@foreach ($filters as $f)
@include('products.care-item')
@endforeach
</ul>
@elseif ($category === 'water-softeners')
<p data-de="Ein Wasserenthärter arbeitet mit Regeneriersalz und braucht in der Regel keine Wechselfilter." data-en="A water softener works with regeneration salt and usually needs no replacement filters.">Ein Wasserenthärter arbeitet mit Regeneriersalz und braucht in der Regel keine Wechselfilter.</p>
@elseif (! in_array($category, ['hydrogen-bottles', 'components'], true))
<p data-de="Der Hersteller nennt für dieses Gerät öffentlich keine Wechselfilter. Wir fragen die Angaben an." data-en="The manufacturer does not publish replacement filters for this device. We are requesting the information.">Der Hersteller nennt für dieses Gerät öffentlich keine Wechselfilter. Wir fragen die Angaben an.</p>
@endif
@if ($parts->isNotEmpty())
<h3 data-de="Ersatzteile &amp; Zubehör" data-en="Spare parts &amp; accessories">Ersatzteile &amp; Zubehör</h3>
<ul class="care-list">
@foreach ($parts->take(6) as $f)
@include('products.care-item')
@endforeach
</ul>
@if ($parts->count() > 6)
<details class="care-more"><summary data-de="Weitere Teile anzeigen ({{ $parts->count() - 6 }})" data-en="Show more parts ({{ $parts->count() - 6 }})">Weitere Teile anzeigen ({{ $parts->count() - 6 }})</summary>
<ul class="care-list">
@foreach ($parts->slice(6) as $f)
@include('products.care-item')
@endforeach
</ul></details>
@endif
@elseif ($category !== 'components')
<p class="wm-note" data-de="Zu Ersatzteilen liegen uns noch keine Herstellerangaben vor." data-en="We have no manufacturer information on spare parts yet.">Zu Ersatzteilen liegen uns noch keine Herstellerangaben vor.</p>
@endif
@if ($product->brand && ($filters->isNotEmpty() || $parts->isNotEmpty()))
<p><a href="/ersatzfilter/marke/{{ $product->brand->slug }}" data-de="Alle Ersatzfilter für {{ $product->brand->name }}" data-en="All replacement filters for {{ $product->brand->name }}">Alle Ersatzfilter für {{ $product->brand->name }}</a></p>
@endif
@if ($checked)
<p class="wm-note"><span data-de="Preise und Links geprüft am" data-en="Prices and links checked on">Preise und Links geprüft am</span> {{ $checked->format('d.m.Y') }}. <span data-de="Preise können sich beim Händler ändern." data-en="Shop prices may change.">Preise können sich beim Händler ändern.</span></p>
@endif
</section>
@endif
<section class="wm-panel" id="kosten">
@if ($running)
<h2 data-de="Was kostet das Gerät wirklich?" data-en="What does the device really cost?">Was kostet das Gerät wirklich?</h2>
@php($atLeast = $running['open'] ? ['mind. ', 'at least '] : ['', ''])
<div class="tco-result">
<div class="tco-figure"><b data-de="{{ $atLeast[0].$eur($running['per_year']) }}" data-en="{{ $atLeast[1].$eur($running['per_year']) }}">{{ $atLeast[0].$eur($running['per_year']) }}</b><span data-de="laufende Kosten pro Jahr" data-en="running cost per year">laufende Kosten pro Jahr</span></div>
@if ($tco)
<div class="tco-figure"><b data-de="{{ $atLeast[0].$eur($tco['total5y']) }}" data-en="{{ $atLeast[1].$eur($tco['total5y']) }}">{{ $atLeast[0].$eur($tco['total5y']) }}</b><span data-de="Gesamtkosten in {{ $tco['years'] }} Jahren inkl. Gerät" data-en="total over {{ $tco['years'] }} years incl. device">Gesamtkosten in {{ $tco['years'] }} Jahren inkl. Gerät</span></div>
@endif
</div>
@php($years = $tco['years'] ?? 5)
@php($lines = array_values(array_filter([
    $tco ? ['Gerät', 'Device', '#075fae', null, $tco['price']] : null,
    ['Filter', 'Filters', '#13a9c7', $running['filters'], $running['filters'] * $years],
    ['Salz', 'Salt', '#9a7fd1', $running['salt'], $running['salt'] * $years],
    ['Wasser', 'Water', '#7cc5a1', $running['water'], $running['water'] * $years],
    ['Strom', 'Electricity', '#f0b44c', $running['power'], $running['power'] * $years],
], fn ($l) => $l && $l[4] > 0.5)))
@php($sum = array_sum(array_column($lines, 4)) ?: 1)
<div class="tco-bar" aria-hidden="true">@foreach ($lines as $l)<i style="width:{{ round($l[4] / $sum * 100, 1) }}%;background:{{ $l[2] }}"></i>@endforeach</div>
<table class="spec-table">
<tr><td></td><td><b data-de="pro Jahr" data-en="per year">pro Jahr</b></td><td><b data-de="{{ $years }} Jahre" data-en="{{ $years }} years">{{ $years }} Jahre</b></td></tr>
@foreach ($lines as [$de, $en, $color, $year, $all])
<tr><td><span class="tco-legend"><span><em style="background:{{ $color }}"></em><span data-de="{{ $de }}" data-en="{{ $en }}">{{ $de }}</span></span></span></td><td>{{ $year === null ? '–' : $eur($year) }}</td><td>{{ $eur($all) }}</td></tr>
@endforeach
</table>
@if (! $tco)
<p class="wm-note" data-de="Ohne Gerätepreis, weil kein Preis in Euro vorliegt." data-en="Without the device price, because no price in euros is available.">Ohne Gerätepreis, weil kein Preis in Euro vorliegt.</p>
@endif
@if ($running['open'])
<p class="wm-note"><span data-de="Nicht enthalten, weil Preis in Euro oder Wechselintervall fehlt:" data-en="Not included, because the price in euros or the change interval is missing:">Nicht enthalten, weil Preis in Euro oder Wechselintervall fehlt:</span> {{ implode(', ', array_slice($running['open'], 0, 6)) }}</p>
@endif
@php($s = \App\Support\Tco::SOFTENER)
@php($d = \App\Support\Tco::DEFAULTS)
@if ($running['salt'] > 0)
<p class="wm-note" data-de="Annahmen: {{ $s['persons'] }} Personen mit je {{ $s['liters_per_person_day'] }} l Wasser pro Tag, Enthärtung um {{ $s['hardness_drop_dh'] }} °dH, rund {{ round($running['salt_kg']) }} kg Salz pro Jahr zu {{ number_format($s['salt_price_kg'], 2, ',', '.') }} €/kg. Salzverbrauch nach Herstellerangabe, ohne Wartung durch den Fachbetrieb." data-en="Assumptions: {{ $s['persons'] }} people using {{ $s['liters_per_person_day'] }} l of water a day each, hardness reduced by {{ $s['hardness_drop_dh'] }} °dH, about {{ round($running['salt_kg']) }} kg of salt per year at {{ number_format($s['salt_price_kg'], 2) }} €/kg. Salt use as stated by the manufacturer, without professional maintenance.">Annahmen: {{ $s['persons'] }} Personen mit je {{ $s['liters_per_person_day'] }} l Wasser pro Tag, Enthärtung um {{ $s['hardness_drop_dh'] }} °dH, rund {{ round($running['salt_kg']) }} kg Salz pro Jahr zu {{ number_format($s['salt_price_kg'], 2, ',', '.') }} €/kg. Salzverbrauch nach Herstellerangabe, ohne Wartung durch den Fachbetrieb.</p>
@elseif ($running['household'])
<p class="wm-note" data-de="Filterwechsel nach Herstellerangabe. Der Wasserverbrauch des Haushalts ist nicht enthalten." data-en="Filter changes as stated by the manufacturer. The water used by the household is not included.">Filterwechsel nach Herstellerangabe. Der Wasserverbrauch des Haushalts ist nicht enthalten.</p>
@else
<p class="wm-note"><span data-de="Annahmen: {{ $d['liters_per_day'] }} l Trinkwasser pro Tag, {{ number_format($d['water_price_m3'], 2, ',', '.') }} €/m³ Wasser und Abwasser, {{ number_format($d['power_price_kwh'], 2, ',', '.') }} €/kWh für den Standby-Betrieb. Bei einer Spanne gilt das längere Wechselintervall." data-en="Assumptions: {{ $d['liters_per_day'] }} l of drinking water a day, {{ number_format($d['water_price_m3'], 2) }} €/m³ for water and sewage, {{ number_format($d['power_price_kwh'], 2) }} €/kWh for standby. Where a range is given, the longer change interval is used.">Annahmen: {{ $d['liters_per_day'] }} l Trinkwasser pro Tag, {{ number_format($d['water_price_m3'], 2, ',', '.') }} €/m³ Wasser und Abwasser, {{ number_format($d['power_price_kwh'], 2, ',', '.') }} €/kWh für den Standby-Betrieb. Bei einer Spanne gilt das längere Wechselintervall.</span>@if ($tco && $tco['per_liter_label']) <span data-de="Das ergibt {{ $tco['per_liter_label'] }}." data-en="That is {{ str_replace([',', 'ct/l'], ['.', 'cents per litre'], $tco['per_liter_label']) }}.">Das ergibt {{ $tco['per_liter_label'] }}.</span>@endif</p>
@endif
@if (! $running['household'])
<p><a class="btn small" href="/kostenrechner?product={{ $product->slug }}" data-de="Mit eigenen Werten berechnen" data-en="Calculate with your own values">Mit eigenen Werten berechnen</a></p>
@endif
@else
<h2 data-de="Was kostet der Betrieb?" data-en="What does it cost to run?">Was kostet der Betrieb?</h2>
@if ($category === 'water-softeners')
<p data-de="Für diesen Enthärter fehlen noch Angaben zum Salzverbrauch pro Regeneration. Ohne sie nennen wir keine Betriebskosten." data-en="The salt consumption per regeneration of this softener is not known yet. Without it we state no running cost.">Für diesen Enthärter fehlen noch Angaben zum Salzverbrauch pro Regeneration. Ohne sie nennen wir keine Betriebskosten.</p>
@else
<p data-de="Für dieses Gerät liegen noch keine Ersatzfilterpreise in Euro mit Wechselintervall vor. Mit dem Kostenrechner können Sie die Gesamtkosten selbst abschätzen." data-en="Replacement filter prices in euros with a change interval are not available for this device yet. Use the cost calculator to estimate the total cost yourself.">Für dieses Gerät liegen noch keine Ersatzfilterpreise in Euro mit Wechselintervall vor. Mit dem Kostenrechner können Sie die Gesamtkosten selbst abschätzen.</p>
@endif
<p><a class="btn small" href="/kostenrechner?product={{ $product->slug }}" data-de="Zum Kostenrechner" data-en="Open cost calculator">Zum Kostenrechner</a> <button class="btn small" type="button" data-compare="{{ $product->compareCard()['id'] }}" data-de="+ Zum Vergleich" data-en="+ Add to compare">+ Zum Vergleich</button></p>
@endif
</section>
@php($removal = \App\Support\Removal::rows($product))
@if ($removal)
<section class="wm-panel" id="entfernt">
<h2 data-de="Was entfernt das Gerät?" data-en="What does the device remove?">Was entfernt das Gerät?</h2>
<table class="spec-table">
@foreach ($removal as $r)
@php($about = \App\Support\Contaminants::REMOVAL_PAGES[$r['key']] ?? null)
<tr><td>@if ($about)<a class="removal-link" href="{{ \App\Support\Contaminants::url($about) }}" data-de="{{ $r['de'] }}" data-en="{{ $r['en'] }}">{{ $r['de'] }}</a>@else<span data-de="{{ $r['de'] }}" data-en="{{ $r['en'] }}">{{ $r['de'] }}</span>@endif</td><td class="{{ $r['state'] === 'rate' ? 'care-rate' : ($r['state'] === 'named' ? '' : 'care-weak') }}" data-de="{{ $r['value_de'] }}" data-en="{{ $r['value_en'] }}">{{ $r['value_de'] }}</td></tr>
@endforeach
</table>
<p class="wm-note">@if (in_array('rate', array_column($removal, 'state'), true))<span data-de="Prozentwerte sind Angaben des Herstellers." data-en="Percentages are manufacturer information.">Prozentwerte sind Angaben des Herstellers.</span>@if (! $product->needs_check && $product->source_url && preg_match('#^https?://#i', $product->source_url)) <a href="{{ $product->source_url }}" rel="nofollow noopener" target="_blank" data-de="Quelle" data-en="Source">Quelle</a>.@endif @endif @if (in_array('typical', array_column($removal, 'state'), true))<span data-de="„Typischerweise“ beschreibt die Filtertechnik allgemein und ist kein Messwert dieses Geräts." data-en="“Typically” describes the filter technology in general and is not a measured value of this device.">„Typischerweise“ beschreibt die Filtertechnik allgemein und ist kein Messwert dieses Geräts.</span>@endif</p>
</section>
@endif
@php($fit = \App\Support\Suitability::rows($product))
@if (array_filter($fit, fn ($r) => $r['value_de'] !== null))
<section class="wm-panel" id="passt">
<h2 data-de="Passt das Gerät zu mir?" data-en="Does the device fit my home?">Passt das Gerät zu mir?</h2>
<table class="spec-table">
@foreach ($fit as $r)
<tr><td data-de="{{ $r['de'] }}" data-en="{{ $r['en'] }}">{{ $r['de'] }}</td>@if ($r['value_de'] === null)<td class="care-weak" data-de="keine Herstellerangabe" data-en="no manufacturer information">keine Herstellerangabe</td>@else<td data-de="{{ $r['value_de'] }}" data-en="{{ $r['value_en'] }}">{{ $r['value_de'] }}</td>@endif</tr>
@endforeach
</table>
<p class="wm-note"><span data-de="Ihre Wasserhärte erfahren Sie beim örtlichen Wasserversorger." data-en="Your local water supplier can tell you the water hardness.">Ihre Wasserhärte erfahren Sie beim örtlichen Wasserversorger.</span> <a href="/wasserqualitaet" data-de="Wasserqualität prüfen" data-en="Check water quality">Wasserqualität prüfen</a></p>
</section>
@endif
