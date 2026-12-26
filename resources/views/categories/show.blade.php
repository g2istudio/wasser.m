@php
    $site = config('wasser.site_url');
    $isEn = app()->getLocale() === 'en';
    $canonical = $site.'/kategorien/'.$key;
    $money = fn ($v) => ($isEn ? '€'.number_format($v, 0, '.', ',') : number_format($v, 0, ',', '.').' €');
    $json = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG;
    $prefix = $site.($isEn ? '/en' : '');
    $ld = ['@context' => 'https://schema.org', '@type' => 'CollectionPage', 'inLanguage' => $isEn ? 'en' : 'de', 'name' => $text['h1'], 'url' => $prefix.'/kategorien/'.$key, 'description' => $meta['description'],
        'mainEntity' => ['@type' => 'ItemList', 'numberOfItems' => $products->count(), 'itemListElement' => $products->take(\App\Support\CategoryPages::CARDS)->map(fn ($p, $i) => [
            '@type' => 'ListItem', 'position' => $i + 1, 'url' => $prefix.'/products/'.$p->slug, 'name' => $p->fullName()])->values()->all()]];
    $crumbs = ['@context' => 'https://schema.org', '@type' => 'BreadcrumbList', 'itemListElement' => [
        ['@type' => 'ListItem', 'position' => 1, 'name' => $isEn ? 'Home' : 'Startseite', 'item' => $prefix.($isEn ? '' : '/')],
        ['@type' => 'ListItem', 'position' => 2, 'name' => $isEn ? 'Categories' : 'Kategorien', 'item' => $prefix.'/kategorien'],
        ['@type' => 'ListItem', 'position' => 3, 'name' => $text['h1'], 'item' => $prefix.'/kategorien/'.$key]]];
    $clean = fn ($v) => $v === null || in_array($v, ['', '—', '-'], true) ? '—' : (is_array($v) ? implode(', ', $v) : $v);
@endphp
@extends('layouts.site', ['locale' => app()->getLocale(), 'title' => $meta['title'], 'description' => $meta['description']])

@push('head')
<link rel="canonical" href="{{ $canonical }}">
<meta name="robots" content="index,follow,max-image-preview:large,max-snippet:-1">
@if ($isEn)
<meta name="wm-title-en" content="{{ $meta['title'] }}">
<meta name="wm-description-en" content="{{ $meta['description'] }}">
@endif
<meta property="og:title" content="{{ $meta['title'] }}">
<meta property="og:description" content="{{ $meta['description'] }}">
<meta property="og:type" content="website">
<meta property="og:url" content="{{ $prefix.'/kategorien/'.$key }}">
<meta property="og:site_name" content="WASSER.MARKET">
<meta property="og:locale" content="{{ $isEn ? 'en_US' : 'de_DE' }}">
<meta property="og:image" content="{{ $image }}">
<meta name="twitter:card" content="summary_large_image">
<script type="application/ld+json">{!! json_encode($ld, $json) !!}</script>
<script type="application/ld+json">{!! json_encode($crumbs, $json) !!}</script>
@endpush

@section('main')
<main>
<div class="container category-page">
<div class="breadcrumbs"><a href="/">{{ $isEn ? 'Home' : 'Startseite' }}</a> / <a href="/kategorien">{{ $isEn ? 'Categories' : 'Kategorien' }}</a> / {{ $text['h1'] }}</div>
<div class="page-head">
<h1>{{ $text['h1'] }}</h1>
<p class="lead">{{ $text['lead'] }}</p>
</div>
<div class="category-facts">
<div><b>{{ $products->count() }}</b><span>{{ $isEn ? 'models' : 'Modelle' }}</span></div>
<div><b>{{ $brands->count() }}</b><span>{{ $isEn ? 'brands' : 'Marken' }}</span></div>
@if ($priced > 1)
<div><b>{{ $money($min) }} – {{ $money($max) }}</b><span>{{ $isEn ? "what most models cost ($priced with a euro price)" : "kosten die meisten Modelle ($priced mit Europreis)" }}</span></div>
@endif
</div>
<section class="wm-panel category-text">
@foreach ($text['intro'] as $p)
<p>{{ $p }}</p>
@endforeach
</section>
<section class="section">
<h2>{{ $text['name'] }}: {{ $isEn ? 'models at a glance' : 'Modelle im Überblick' }}</h2>
<div class="category-table-wrap"><table class="spec-table category-table">
<thead><tr><th>{{ $isEn ? 'Model' : 'Modell' }}</th><th>{{ $isEn ? 'Price' : 'Preis' }}</th><th>{{ $isEn ? 'Capacity' : 'Leistung' }}</th><th>{{ $isEn ? 'Filter stages' : 'Filterstufen' }}</th><th>{{ $isEn ? 'Running costs per year' : 'Laufende Kosten pro Jahr' }}</th></tr></thead>
<tbody>
@foreach ($top as $p)
@php($card = $p->compareCard())
@php($tco = $p->tco())
<tr><td><a href="/products/{{ $p->slug }}">{{ $p->fullName() }}</a></td><td class="nowrap">{{ $p->price ? $p->money($p->price) : '—' }}</td><td>{{ $clean($card['flow'] ?? null) }}</td><td>{{ $clean($card['stages'] ?? null) }}</td><td>{{ $tco ? ($tco['open'] ? ($isEn ? 'from ' : 'ab ') : '').$money($tco['per_year']) : '—' }}</td></tr>
@endforeach
</tbody>
</table></div>
<p class="meta">{{ $isEn ? 'Order: models with a price, a photo and the most complete data first, brands mixed. This is not a test ranking. “—” means: no reliable data available.' : 'Reihenfolge: zuerst Modelle mit Preis, Foto und den vollständigsten Daten, Marken gemischt. Das ist keine Testrangliste. „—“ bedeutet: keine belastbare Angabe vorhanden.' }}</p>
</section>
<section class="wm-panel category-text">
<h2>{{ $text['name'] }}: {{ $isEn ? 'what to look for when buying' : 'Worauf Sie beim Kauf achten sollten' }}</h2>
<ul>
@foreach ($text['checks'] as [$name, $explain])
<li><b>{{ $name }}:</b> {{ $explain }}</li>
@endforeach
</ul>
<p><a class="btn primary" href="/finder">{{ $isEn ? 'Find a suitable system' : 'Passende Anlage finden' }}</a> <a class="btn" href="/kostenrechner">{{ $isEn ? 'Calculate costs' : 'Kosten berechnen' }}</a></p>
</section>
<section class="section">
<h2>{{ $isEn ? 'All models' : 'Alle Modelle' }}</h2>
<div class="product-grid">
@foreach ($products->take(\App\Support\CategoryPages::CARDS) as $p)
@include('products.card', ['card' => $p->compareCard()])
@endforeach
</div>
@if ($products->count() > \App\Support\CategoryPages::CARDS)
<h3>{{ $isEn ? 'More models' : 'Weitere Modelle' }}</h3>
<ul class="category-more">
@foreach ($products->slice(\App\Support\CategoryPages::CARDS) as $p)
<li><a href="/products/{{ $p->slug }}">{{ $p->fullName() }}</a></li>
@endforeach
</ul>
@endif
</section>
@if ($pairs->isNotEmpty())
<section class="wm-panel">
<h2>{{ $isEn ? 'Direct comparisons' : 'Direkte Vergleiche' }}</h2>
@include('tools.pair-links', ['pairs' => $pairs])
</section>
@endif
<section class="wm-panel category-text">
<h2>{{ $isEn ? 'Frequently asked questions: ' : 'Häufige Fragen: ' }}{{ $text['name'] }}</h2>
@foreach ($text['faq'] as [$q, $a])
<h3>{{ $q }}</h3>
<p>{{ $a }}</p>
@endforeach
</section>
<section class="wm-panel">
<h2>{{ $isEn ? 'Related guides and categories' : 'Passende Ratgeber und Kategorien' }}</h2>
<ul class="category-more">
@foreach (\App\Support\CategoryPages::ARTICLES as $article => $keys)
@if (in_array($key, $keys, true) && ($title = \App\Models\Page::where('path', 'articles/'.$article.($isEn ? '-en' : ''))->value('title')))
<li><a href="/articles/{{ $article }}">{{ trim(preg_replace('/\s*\|\s*WASSER\.MARKET$/', '', $title)) }}</a></li>
@endif
@endforeach
@foreach ($counts as $other => $n)
@if ($other !== $key)
<li><a href="{{ \App\Support\CategoryPages::url($other) }}">{{ \App\Support\CategoryPages::text($other)['name'] }} ({{ $n }})</a></li>
@endif
@endforeach
</ul>
@if ($brands->isNotEmpty())
<h3>{{ $isEn ? 'Brands in this category' : 'Marken in dieser Kategorie' }}</h3>
<p>@foreach ($brands as $brand)<a href="/brands/{{ $brand->slug }}">{{ $brand->name }}</a>@if (! $loop->last) · @endif @endforeach</p>
@endif
</section>
</div>
</main>
@endsection
