@php
    use App\Support\FilterCatalog;
    $isEn = app()->getLocale() === 'en';
    $name = $type[$isEn ? 2 : 1];
    $path = '/ersatzfilter/typ/'.$key;
    $title = ($isEn ? "$name: $total models and prices" : "$name: $total Modelle und Preise").($page > 1 ? ($isEn ? " (page $page)" : " (Seite $page)") : '');
    $description = $isEn ? "$name for water filter devices from {$brands->count()} brands: article numbers, matching devices, change intervals, prices and shops."
        : "$name für Wasserfilter-Geräte von {$brands->count()} Marken: Artikelnummern, passende Geräte, Wechselintervalle, Preise und Anbieter.";
    $crumbs = [[$isEn ? 'Home' : 'Startseite', '/'], [$isEn ? 'Replacement filters' : 'Ersatzfilter', '/ersatzfilter'], [$name, $path]];
    $link = fn (int $n) => $path.(($query = http_build_query(array_filter(['marke' => $brand, 'seite' => $n > 1 ? $n : null]))) ? '?'.$query : '');
@endphp
@extends('layouts.site', ['locale' => app()->getLocale(), 'title' => $title, 'description' => $description])

@push('head')
@include('filters.head', ['path' => $path.($page > 1 && $brand === '' ? '?seite='.$page : ''), 'index' => $brand === ''])
@endpush

@section('main')
<main>
<div class="container filter-pages">
<div class="breadcrumbs"><a href="/">{{ $isEn ? 'Home' : 'Startseite' }}</a> / <a href="/ersatzfilter">{{ $isEn ? 'Replacement filters' : 'Ersatzfilter' }}</a> / {{ $name }}</div>
<div class="page-head">
<h1>{{ $name }}</h1>
<p class="lead">{{ $type[$isEn ? 4 : 3] }}</p>
</div>
<div class="category-facts">
<div><b>{{ $total }}</b><span>{{ $isEn ? 'models' : 'Modelle' }}</span></div>
<div><b>{{ $brands->count() }}</b><span>{{ $isEn ? 'device brands' : 'Gerätemarken' }}</span></div>
@if ($facts['months'])
<div><b>{{ FilterCatalog::interval(['months' => $facts['months'], 'months_min' => null], $isEn) }}</b><span>{{ $isEn ? 'most common interval stated' : 'am häufigsten genanntes Intervall' }}</span></div>
@endif
@if ($facts['prices'])
<div><b>{{ \App\Support\Tco::eur((float) $facts['prices'][0], 0) }} – {{ \App\Support\Tco::eur((float) $facts['prices'][1], 0) }}</b><span>{{ $isEn ? 'middle half of the prices' : 'mittlere Hälfte der Preise' }}</span></div>
@endif
</div>
<form class="wm-form filter-brand" method="get" action="{{ $path }}">
<label>{{ $isEn ? 'Brand of your device' : 'Marke Ihres Geräts' }}
<select name="marke" onchange="this.form.submit()">
<option value="">{{ $isEn ? 'All brands' : 'Alle Marken' }}</option>
@foreach ($brands as $b)
<option value="{{ $b['slug'] }}" @selected($brand === $b['slug'])>{{ $b['name'] }}</option>
@endforeach
</select></label>
<noscript><button class="btn small" type="submit">{{ $isEn ? 'Show' : 'Anzeigen' }}</button></noscript>
</form>
<ul class="filter-list">
@foreach ($list as $item)
@include('filters.card')
@endforeach
</ul>
@if ($pages > 1)
<nav class="filter-pager" aria-label="{{ $isEn ? 'Pages' : 'Seiten' }}">
@for ($n = 1; $n <= $pages; $n++)
@if ($n === $page)<b aria-current="page">{{ $n }}</b>@else<a href="{{ $link($n) }}">{{ $n }}</a>@endif
@endfor
</nav>
@endif
<section class="section">
<h2>{{ $isEn ? 'Other types' : 'Weitere Arten' }}</h2>
<ul class="filter-types">
@foreach ($types as $other => $n)
@if ($other !== $key)<li><a href="/ersatzfilter/typ/{{ $other }}"><b>{{ FilterCatalog::TYPES[$other][$isEn ? 2 : 1] }}</b><span>{{ $n }}</span></a></li>@endif
@endforeach
</ul>
</section>
</div>
</main>
@endsection
