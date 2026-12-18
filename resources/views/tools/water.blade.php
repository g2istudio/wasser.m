@php($site = config('wasser.site_url'))
@extends('layouts.site', [
    'title' => 'Wasserhärte & Wasserqualität nach PLZ prüfen | WASSER.MARKET',
    'description' => 'Wie hart ist Ihr Leitungswasser? Härtebereich nach PLZ oder Messwert bestimmen und passende Wasserfilter, Enthärtungs- und Umkehrosmoseanlagen finden.',
])

@push('head')
<link rel="canonical" href="{{ $site }}/wasserqualitaet">
@if ($plz || $manual)<meta name="robots" content="noindex,follow">@endif
@endpush

@section('main')
<main>
<div class="container">
<div class="breadcrumbs"><a href="/">Home</a> / <span data-de="Wasserqualität" data-en="Water quality">Wasserqualität</span></div>
<div class="page-head">
<h1 data-de="Wie hart ist Ihr Wasser?" data-en="How hard is your water?">Wie hart ist Ihr Wasser?</h1>
<p class="lead" data-de="Geben Sie Ihre Postleitzahl ein oder den Härtewert aus der Trinkwasseranalyse Ihres Wasserversorgers. Wir zeigen den Härtebereich und welche Lösung sinnvoll ist." data-en="Enter your postcode or the hardness value from your water supplier's analysis. We show the hardness range and which solution makes sense.">Geben Sie Ihre Postleitzahl ein oder den Härtewert aus der Trinkwasseranalyse Ihres Wasserversorgers. Wir zeigen den Härtebereich und welche Lösung sinnvoll ist.</p>
</div>
<form class="wm-panel water-form" method="get" action="/wasserqualitaet">
<label><span data-de="Postleitzahl" data-en="Postcode">Postleitzahl</span><input name="plz" inputmode="numeric" pattern="\d{5}" maxlength="5" value="{{ $plz }}" placeholder="10115"></label>
<label><span data-de="oder Härte in °dH (falls bekannt)" data-en="or hardness in °dH (if known)">oder Härte in °dH (falls bekannt)</span><input type="number" name="dh" step="0.1" min="0" max="60" value="{{ $manual ? $dh : '' }}" placeholder="z. B. 16,5"></label>
<button class="btn primary" type="submit" data-de="Prüfen" data-en="Check">Prüfen</button>
</form>

@if ($region)
<section class="wm-panel water-result">
<h2>{{ $region->city ?? 'PLZ '.$plz }}@if ($region->supplier) <small>· {{ $region->supplier }}</small>@endif</h2>
<div class="tco-result">
@if ($region->hardness_max_dh !== null)<div class="tco-figure"><b>{{ $region->hardness_min_dh !== null && $region->hardness_min_dh != $region->hardness_max_dh ? number_format($region->hardness_min_dh, 1, ',', '').'–' : '' }}{{ number_format($region->hardness_max_dh, 1, ',', '') }} °dH</b><span data-de="Gesamthärte" data-en="Total hardness">Gesamthärte</span></div>@endif
@if ($region->nitrate_mg_l !== null)<div class="tco-figure"><b>{{ number_format($region->nitrate_mg_l, 1, ',', '') }} mg/l</b><span data-de="Nitrat (Grenzwert 50)" data-en="Nitrate (limit 50)">Nitrat (Grenzwert 50)</span></div>@endif
@if ($region->sodium_mg_l !== null)<div class="tco-figure"><b>{{ number_format($region->sodium_mg_l, 1, ',', '') }} mg/l</b><span>Natrium</span></div>@endif
</div>
<p class="meta"><span data-de="Quelle" data-en="Source">Quelle</span>: <a href="{{ $region->source_url }}" rel="nofollow noopener" target="_blank">{{ parse_url($region->source_url, PHP_URL_HOST) }}</a>@if ($region->measured_on) · <span data-de="Stand" data-en="As of">Stand</span> {{ $region->measured_on->format('m/Y') }}@endif. <span data-de="Werte können je nach Stadtteil abweichen; verbindlich ist die Analyse Ihres Versorgers." data-en="Values may differ by district; your supplier's analysis is binding.">Werte können je nach Stadtteil abweichen; verbindlich ist die Analyse Ihres Versorgers.</span></p>
</section>
@elseif ($plz && ! $manual)
<section class="wm-panel">
<h2 data-de="Für diese PLZ haben wir noch keine geprüften Daten" data-en="We do not have verified data for this postcode yet">Für diese PLZ haben wir noch keine geprüften Daten</h2>
<p data-de="Ihr Wasserversorger veröffentlicht die Trinkwasseranalyse meist auf seiner Website (Suchbegriff: „Trinkwasseranalyse“ + Ihr Ort) oder auf der Jahresabrechnung. Tragen Sie den Wert für die Gesamthärte oben ein. Alternativ zeigt ein Teststreifen aus der Drogerie die Härte in einer Minute." data-en="Your water supplier usually publishes the drinking water analysis on its website (search for “Trinkwasseranalyse” + your town) or on the annual bill. Enter the total hardness above. A test strip from a drugstore also shows the hardness in a minute.">Ihr Wasserversorger veröffentlicht die Trinkwasseranalyse meist auf seiner Website (Suchbegriff: „Trinkwasseranalyse“ + Ihr Ort) oder auf der Jahresabrechnung. Tragen Sie den Wert für die Gesamthärte oben ein. Alternativ zeigt ein Teststreifen aus der Drogerie die Härte in einer Minute.</p>
</section>
@endif

@if ($range)
<section class="wm-panel water-advice">
<h2><span data-de="Härtebereich" data-en="Hardness range">Härtebereich</span>: <span class="hardness hardness-{{ $range['key'] }}" data-de="{{ $range['de'] }}" data-en="{{ $range['en'] }}">{{ $range['de'] }}</span> <small>({{ number_format($dh, 1, ',', '') }} °dH · {{ $range['mmol'] }})</small></h2>
<div class="water-scale"><span style="left:{{ min(100, $dh / 25 * 100) }}%"></span></div>
<div class="water-scale-labels"><span>0</span><span>8,4 °dH</span><span>14 °dH</span><span>25+ °dH</span></div>
<h3 data-de="Was wir empfehlen" data-en="What we recommend">Was wir empfehlen</h3>
<div class="water-recs">
@foreach ($recommendations as $rec)
<a class="water-rec" href="{{ $rec['href'] }}"><b data-de="{{ $rec['title_de'] }}" data-en="{{ $rec['title_en'] }}">{{ $rec['title_de'] }}</b><span data-de="{{ $rec['text_de'] }}" data-en="{{ $rec['text_en'] }}">{{ $rec['text_de'] }}</span></a>
@endforeach
</div>
<p><a class="btn" href="/finder" data-de="Passende Anlage im Finder ermitteln" data-en="Find a matching system">Passende Anlage im Finder ermitteln</a> <a class="btn" href="/professionals{{ $plz ? '?q='.$plz : '' }}" data-de="Fachbetrieb in der Nähe" data-en="Installer nearby">Fachbetrieb in der Nähe</a></p>
</section>
@endif

<section class="wm-panel">
<h2 data-de="Härtebereiche in Deutschland" data-en="Hardness ranges in Germany">Härtebereiche in Deutschland</h2>
<table class="spec-table">
<tr><td><b data-de="weich" data-en="soft">weich</b></td><td>&lt; 8,4 °dH · &lt; 1,5 mmol/l</td></tr>
<tr><td><b data-de="mittel" data-en="medium">mittel</b></td><td>8,4–14 °dH · 1,5–2,5 mmol/l</td></tr>
<tr><td><b data-de="hart" data-en="hard">hart</b></td><td>&gt; 14 °dH · &gt; 2,5 mmol/l</td></tr>
</table>
<p class="meta" data-de="Grundlage: Wasch- und Reinigungsmittelgesetz (WRMG) § 9." data-en="Basis: German Detergents Act (WRMG) § 9.">Grundlage: Wasch- und Reinigungsmittelgesetz (WRMG) § 9.</p>
</section>
</div>
</main>
@endsection
