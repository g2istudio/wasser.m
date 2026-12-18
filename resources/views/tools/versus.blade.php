@php($site = config('wasser.site_url'))
@php($an = $a->fullName())
@php($bn = $b->fullName())
@extends('layouts.site', [
    'title' => $an.' vs. '.$bn.': Vergleich, Kosten & Unterschiede | WASSER.MARKET',
    'description' => $an.' oder '.$bn.'? Unabhängiger Vergleich von Preis, Gesamtkosten über 5 Jahre, Leistung, Filterstufen und Ausstattung.',
])

@push('head')
<link rel="canonical" href="{{ $site }}/vergleich/{{ $a->slug }}-vs-{{ $b->slug }}">
<script type="application/ld+json">{!! json_encode(['@context' => 'https://schema.org', '@type' => 'ItemList', 'name' => $an.' vs. '.$bn, 'itemListElement' => [['@type' => 'ListItem', 'position' => 1, 'url' => $site.'/products/'.$a->slug, 'name' => $an], ['@type' => 'ListItem', 'position' => 2, 'url' => $site.'/products/'.$b->slug, 'name' => $bn]]], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) !!}</script>
@endpush

@section('main')
<main>
<div class="container">
<div class="breadcrumbs"><a href="/">Home</a> / <a href="/compare" data-de="Vergleichen" data-en="Compare">Vergleichen</a> / {{ $an }} vs. {{ $bn }}</div>
<div class="page-head">
<h1>{{ $an }} <span class="vs">vs.</span> {{ $bn }}</h1>
<p class="lead" data-de="Die wichtigsten Unterschiede auf einen Blick, mit Gesamtkosten über fünf Jahre. Daten aus Herstellerangaben und unserer Datenbank." data-en="The key differences at a glance, including the total cost over five years. Data from manufacturer specifications and our database.">Die wichtigsten Unterschiede auf einen Blick, mit Gesamtkosten über fünf Jahre. Daten aus Herstellerangaben und unserer Datenbank.</p>
</div>
<section class="wm-panel versus">
<table class="spec-table versus-table">
<thead><tr><th></th>
@foreach ([$a, $b] as $i => $p)
<th><a href="/products/{{ $p->slug }}">@if ($p->imageUrl())<img src="{{ $p->imageUrl() }}" alt="{{ $p->fullName() }}" loading="lazy">@endif<b>{{ $p->fullName() }}</b></a></th>
@endforeach
</tr></thead>
<tbody>
@foreach ($rows as $key => [$de, $en])
@php($va = $cards[0][$key] ?? '—')
@php($vb = $cards[1][$key] ?? '—')
<tr class="{{ $va !== $vb ? 'diff' : '' }}"><td data-de="{{ $de }}" data-en="{{ $en }}">{{ $de }}</td><td>{{ is_array($va) ? implode(', ', $va) : $va }}</td><td>{{ is_array($vb) ? implode(', ', $vb) : $vb }}</td></tr>
@endforeach
</tbody>
</table>
<p class="meta" data-de="Hervorgehobene Zeilen unterscheiden sich. „—“ bedeutet: keine belastbare Angabe vorhanden." data-en="Highlighted rows differ. “—” means: no reliable data available.">Hervorgehobene Zeilen unterscheiden sich. „—“ bedeutet: keine belastbare Angabe vorhanden.</p>
@if ($cheaper)
<p><b data-de="Günstiger in der Anschaffung:" data-en="Cheaper to buy:">Günstiger in der Anschaffung:</b> {{ $cheaper->fullName() }}</p>
@endif
<p><a class="btn primary" href="/compare?ids={{ $a->legacy_id ?: $a->slug }},{{ $b->legacy_id ?: $b->slug }}" data-de="Im Vergleich weitere Geräte hinzufügen" data-en="Add more devices to the comparison">Im Vergleich weitere Geräte hinzufügen</a> <a class="btn" href="/kostenrechner?product={{ $a->slug }}" data-de="Kosten selbst berechnen" data-en="Calculate costs yourself">Kosten selbst berechnen</a></p>
</section>
@if ($related->isNotEmpty())
<section class="wm-panel">
<h2 data-de="Ähnliche Vergleiche" data-en="Similar comparisons">Ähnliche Vergleiche</h2>
<ul class="versus-links">
@foreach ($related as $pair)
@php([$x, $y] = explode('-vs-', $pair))
<li><a href="/vergleich/{{ $pair }}">{{ \App\Models\Product::where('slug', $x)->first()?->fullName() }} vs. {{ \App\Models\Product::where('slug', $y)->first()?->fullName() }}</a></li>
@endforeach
</ul>
</section>
@endif
</div>
</main>
@endsection
