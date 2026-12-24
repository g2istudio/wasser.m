@php
    $site = config('wasser.site_url');
    $d = \App\Support\Tco::DEFAULTS;
    $prefill = $product ? [
        'name' => $product->fullName(),
        'price' => $product->price,
        'filters' => $product->tco()['filters_per_year'] ?? null,
        'waste' => \App\Support\Tco::wastePerLiter($product),
    ] : null;
@endphp
@extends('layouts.site', [
    'title' => 'Wasserfilter-Kostenrechner: Gesamtkosten & Preis pro Liter | WASSER.MARKET',
    'description' => 'Berechnen Sie die Gesamtkosten einer Wasserfilteranlage über 5 Jahre: Anschaffung, Ersatzfilter, Wasser- und Abwasserkosten, Strom und Preis pro Liter.',
])

@push('head')
<link rel="canonical" href="{{ $site }}/kostenrechner">
<meta name="robots" content="index,follow">
<script type="application/ld+json">{!! json_encode(['@'.'context' => 'https://schema.org', '@type' => 'WebApplication', 'name' => 'Wasserfilter-Kostenrechner', 'url' => $site.'/kostenrechner', 'applicationCategory' => 'UtilitiesApplication', 'offers' => ['@type' => 'Offer', 'price' => 0, 'priceCurrency' => 'EUR']], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) !!}</script>
@endpush

@section('main')
<main>
<div class="container">
<div class="breadcrumbs"><a href="/">Home</a> / <span data-de="Kostenrechner" data-en="Cost calculator">Kostenrechner</span></div>
<div class="page-head">
<h1 data-de="Was kostet ein Wasserfilter wirklich?" data-en="What does a water filter really cost?">Was kostet ein Wasserfilter wirklich?</h1>
<p class="lead" data-de="Anschaffung, Ersatzfilter, Wasser inklusive Abwasser und Strom: die Gesamtkosten und der Preis pro Liter auf einen Blick." data-en="Purchase, replacement filters, water including wastewater and electricity: total cost and price per liter at a glance.">Anschaffung, Ersatzfilter, Wasser inklusive Abwasser und Strom: die Gesamtkosten und der Preis pro Liter auf einen Blick.</p>
</div>
<div class="wm-grid-2">
<form class="wm-panel wm-form" id="tcoForm" onsubmit="return false">
@if ($prefill)<p class="wm-note"><span data-de="Vorausgefüllt mit" data-en="Prefilled with">Vorausgefüllt mit</span> <strong>{{ $prefill['name'] }}</strong></p>@endif
<label><span data-de="Kaufpreis (€)" data-en="Purchase price (€)">Kaufpreis (€)</span><input type="number" min="0" step="1" name="price" value="{{ $prefill['price'] ?? 1000 }}"></label>
<label><span data-de="Ersatzfilter pro Jahr (€)" data-en="Replacement filters per year (€)">Ersatzfilter pro Jahr (€)</span><input type="number" min="0" step="1" name="filters" value="{{ $prefill['filters'] ?? 120 }}"></label>
<div class="row">
<label><span data-de="Liter pro Tag" data-en="Liters per day">Liter pro Tag</span><input type="number" min="1" step="1" name="liters" value="{{ $d['liters_per_day'] }}"></label>
<label><span data-de="Jahre" data-en="Years">Jahre</span><input type="number" min="1" max="15" step="1" name="years" value="{{ $d['years'] }}"></label>
</div>
<div class="row">
<label><span data-de="Abwasser pro Liter Reinwasser" data-en="Wastewater per liter of pure water">Abwasser pro Liter Reinwasser</span><input type="number" min="0" step="0.05" name="waste" value="{{ $prefill['waste'] ?? 0.5 }}"></label>
<label><span data-de="Wasserpreis inkl. Abwasser (€/m³)" data-en="Water price incl. sewage (€/m³)">Wasserpreis inkl. Abwasser (€/m³)</span><input type="number" min="0" step="0.1" name="water" value="{{ $d['water_price_m3'] }}"></label>
</div>
<div class="row">
<label><span data-de="Standby-Leistung (W)" data-en="Standby power (W)">Standby-Leistung (W)</span><input type="number" min="0" step="0.5" name="standby" value="0"></label>
<label><span data-de="Strompreis (€/kWh)" data-en="Electricity price (€/kWh)">Strompreis (€/kWh)</span><input type="number" min="0" step="0.01" name="power" value="{{ $d['power_price_kwh'] }}"></label>
</div>
<label><span data-de="Vergleich: Flaschenwasser (€ pro Liter)" data-en="Comparison: bottled water (€ per liter)">Vergleich: Flaschenwasser (€ pro Liter)</span><input type="number" min="0" step="0.05" name="bottle" value="0.40"></label>
</form>
<div class="wm-panel">
<h2 data-de="Ergebnis" data-en="Result">Ergebnis</h2>
<div class="tco-result">
<div class="tco-figure"><b id="tcoTotal">—</b><span data-de="Gesamtkosten" data-en="Total cost">Gesamtkosten</span></div>
<div class="tco-figure"><b id="tcoLiter">—</b><span data-de="pro Liter" data-en="per liter">pro Liter</span></div>
<div class="tco-figure"><b id="tcoYear">—</b><span data-de="laufende Kosten pro Jahr" data-en="running cost per year">laufende Kosten pro Jahr</span></div>
<div class="tco-figure"><b id="tcoSave">—</b><span data-de="Ersparnis ggü. Flaschenwasser" data-en="saving vs bottled water">Ersparnis ggü. Flaschenwasser</span></div>
</div>
<div class="tco-bar" id="tcoBar"></div>
<div class="tco-legend"><span><em style="background:#075fae"></em><span data-de="Kaufpreis" data-en="Purchase">Kaufpreis</span></span><span><em style="background:#13a9c7"></em><span data-de="Filter" data-en="Filters">Filter</span></span><span><em style="background:#7cc5a1"></em><span data-de="Wasser" data-en="Water">Wasser</span></span><span><em style="background:#f0b44c"></em><span data-de="Strom" data-en="Electricity">Strom</span></span></div>
<p class="wm-note" data-de="Annahmen: Durchschnittspreise in Deutschland, Filterwechsel nach Herstellerangabe. Die tatsächlichen Kosten hängen von Wasserqualität und Verbrauch ab." data-en="Assumptions: average prices in Germany, filter changes as specified by the manufacturer. Actual costs depend on water quality and usage.">Annahmen: Durchschnittspreise in Deutschland, Filterwechsel nach Herstellerangabe. Die tatsächlichen Kosten hängen von Wasserqualität und Verbrauch ab.</p>
<p><a class="btn" href="/compare" data-de="Geräte vergleichen" data-en="Compare devices">Geräte vergleichen</a> <a class="btn" href="/finder" data-de="Passende Anlage finden" data-en="Find the right system">Passende Anlage finden</a></p>
</div>
</div>
</div>
</main>
@endsection

@push('scripts')
<script>
(function(){
  const f=document.getElementById('tcoForm');
  const eur=(v,d)=>new Intl.NumberFormat('de-DE',{style:'currency',currency:'EUR',maximumFractionDigits:d,minimumFractionDigits:d}).format(v);
  function calc(){
    const v=n=>parseFloat(f.elements[n].value)||0;
    const years=Math.max(1,v('years')),liters=Math.max(1,v('liters'))*365;
    const water=liters*(1+v('waste'))*v('water')/1000, power=v('standby')*24*365/1000*v('power'), filters=v('filters');
    const running=filters+water+power,total=v('price')+years*running,perLiter=total/(liters*years);
    const bottle=v('bottle')*liters*years;
    document.getElementById('tcoTotal').textContent=eur(total,0)+' / '+years+' J.';
    document.getElementById('tcoLiter').textContent=(perLiter*100).toFixed(1).replace('.',',')+' ct';
    document.getElementById('tcoYear').textContent=eur(running,0);
    document.getElementById('tcoSave').textContent=eur(Math.max(0,bottle-total),0);
    const parts=[[v('price'),'#075fae'],[filters*years,'#13a9c7'],[water*years,'#7cc5a1'],[power*years,'#f0b44c']];
    document.getElementById('tcoBar').innerHTML=parts.map(([x,c])=>`<i style="width:${total?x/total*100:0}%;background:${c}"></i>`).join('');
  }
  f.addEventListener('input',calc);calc();
})();
</script>
@endpush
