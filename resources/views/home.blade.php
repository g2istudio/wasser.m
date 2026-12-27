@php
$isEn = app()->getLocale() === 'en';
$site = config('wasser.site_url');
$num = fn ($n) => number_format($n, 0, ',', $isEn ? ',' : '.');
$title = 'Wasserfilter vergleichen: Umkehrosmose, Enthärter & mehr | WASSER.MARKET';
$description = $num($productCount).' Wasserfilter und Umkehrosmoseanlagen von '.$num($brandCount).' Marken: technische Daten, Preise, Filterkosten und direkte Vergleiche.';
$graph = ['@context' => 'https://schema.org', '@graph' => [
    ['@type' => 'Organization', '@id' => $site.'/#organization', 'name' => 'WASSER.MARKET', 'url' => $site.'/', 'logo' => $site.'/assets/img/wasser-market-logo.jpg'],
    ['@type' => 'WebSite', '@id' => $site.'/#website', 'url' => $site.'/', 'name' => 'WASSER.MARKET', 'inLanguage' => ['de', 'en'], 'publisher' => ['@id' => $site.'/#organization']],
]];
@endphp
@extends('layouts.site', ['locale' => app()->getLocale(), 'title' => $title, 'description' => $description])

@push('head')
<link rel="canonical" href="{{ $site }}/">
<meta name="robots" content="index,follow,max-image-preview:large,max-snippet:-1,max-video-preview:-1">
<meta name="wm-title-en" content="Compare water filters, reverse osmosis systems &amp; softeners | WASSER.MARKET">
<meta name="wm-description-en" content="{{ $num($productCount) }} water filters and reverse osmosis systems from {{ $num($brandCount) }} brands: technical data, prices, filter costs and direct comparisons.">
<meta property="og:title" content="{{ $title }}">
<meta property="og:description" content="{{ $description }}">
<meta property="og:type" content="website">
<meta property="og:url" content="{{ $site }}/">
<meta property="og:image" content="{{ $site }}/assets/img/wasser-market-logo.jpg">
<meta name="twitter:card" content="summary_large_image">
<script type="application/ld+json">{!! json_encode($graph, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) !!}</script>
@endpush

@section('main')
<main>
<section class="hero"><div class="container hero-grid">
<div class="hero-main">
<div class="eyebrow">{{ $isEn ? 'Independent database for water technology' : 'Datenbank für Wassertechnologie' }}</div>
<h1>{{ $isEn ? 'Compare water filters with clear data' : 'Wasserfilter vergleichen, mit klaren Daten' }}</h1>
<p class="lead">{{ $isEn ? 'Reverse osmosis, drinking water filters, softeners and more: technical data, prices and the cost of replacement filters side by side.' : 'Umkehrosmose, Trinkwasserfilter, Enthärter und mehr: technische Daten, Preise und Kosten für Ersatzfilter nebeneinander.' }}</p>
<div class="searchbar"><input autocomplete="off" class="product-search" placeholder="{{ $isEn ? 'Search model, manufacturer or article number' : 'Modell, Hersteller oder Artikelnummer suchen' }}"><button class="btn primary">{{ $isEn ? 'Search database' : 'Datenbank durchsuchen' }}</button></div>
<div class="quicklinks"><a class="chip" href="/finder">{{ $isEn ? 'Find the right system' : 'Passende Anlage finden' }}</a><a class="chip" href="/ersatzfilter">{{ $isEn ? 'Replacement filter for my device' : 'Ersatzfilter für mein Gerät' }}</a><a class="chip" href="/wasserqualitaet">{{ $isEn ? 'Water quality by postcode' : 'Wasserqualität nach PLZ' }}</a><a class="chip" href="/kostenrechner">{{ $isEn ? 'Cost calculator' : 'Kostenrechner' }}</a></div>
</div>
<aside class="hero-side">
<h2 class="hero-side-title">{{ $isEn ? 'In the database' : 'In der Datenbank' }}</h2>
<div class="statgrid">
<div class="stat"><b>{{ $num($productCount) }}</b><span>{{ $isEn ? 'Product models' : 'Produktmodelle' }}</span></div>
<div class="stat"><b>{{ $num($brandCount) }}</b><span>{{ $isEn ? 'Brands' : 'Marken' }}</span></div>
<div class="stat"><b>{{ $num($pricedCount) }}</b><span>{{ $isEn ? 'Models with price' : 'Modelle mit Preis' }}</span></div>
<div class="stat"><b>{{ count($counts) }}</b><span>{{ $isEn ? 'Categories' : 'Kategorien' }}</span></div>
</div>
</aside>
</div></section>
<section class="section"><div class="container">
<div class="section-head"><div><h2>{{ $isEn ? 'Browse by category' : 'Nach Kategorie stöbern' }}</h2><p>{{ $isEn ? 'Start with the type of device you need.' : 'Beginnen Sie mit der Bauart, die Sie brauchen.' }}</p></div><a class="link" href="/kategorien">{{ $isEn ? 'All categories' : 'Alle Kategorien' }} →</a></div>
@include('categories.grid')
</div></section>
<section class="section"><div class="container">
<div class="section-head"><div><h2>{{ $isEn ? 'Well documented devices' : 'Gut dokumentierte Geräte' }}</h2><p>{{ $isEn ? 'One device per category with particularly complete data.' : 'Je Kategorie ein Gerät mit besonders vollständigen Daten.' }}</p></div><a class="link" href="/products">{{ $isEn ? 'Open catalogue' : 'Zum Katalog' }} →</a></div>
<div class="product-grid">
@foreach ($featured as $p)
@include('products.card', ['card' => $p->compareCard()])
@endforeach
</div>
</div></section>
@if (count($pairs))
<section class="section"><div class="container">
<div class="section-head"><div><h2>{{ $isEn ? 'Direct comparisons' : 'Direkte Vergleiche' }}</h2><p>{{ $isEn ? 'Two devices, all data side by side.' : 'Zwei Geräte, alle Daten nebeneinander.' }}</p></div><a class="link" href="/compare">{{ $isEn ? 'Own comparison' : 'Eigener Vergleich' }} →</a></div>
@include('tools.pair-links')
</div></section>
@endif
<section class="section"><div class="container">
<div class="section-head"><div><h2>{{ $isEn ? 'Guides' : 'Ratgeber' }}</h2></div><a class="link" href="/knowledge">{{ $isEn ? 'All guides' : 'Alle Ratgeber' }} →</a></div>
@include('partials.guides')
</div></section>
@if ($reviews->isNotEmpty())
<section class="section"><div class="container"><div class="panel">
<h2 style="margin-top:0">{{ $isEn ? 'Latest user reviews' : 'Neueste Nutzerbewertungen' }}</h2>
@include('partials.reviews')
</div></div></section>
@endif
</main>
@endsection
