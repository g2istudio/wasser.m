@php
    use App\Support\CategoryPages;

    $isEn = app()->getLocale() === 'en';
    $prefix = config('wasser.site_url').($isEn ? '/en' : '');
    $title = $isEn ? 'Types of water filters: '.count($counts).' categories compared' : 'Wasserfilter-Arten: '.count($counts).' Kategorien im Vergleich';
    $description = $isEn ? 'All types of water filters at a glance: osmosis, drinking water filters, softeners, shower filters and jugs, with usual prices, installation and use.'
        : 'Alle Arten von Wasserfiltern im Überblick: Osmose, Trinkwasserfilter, Enthärter, Duschfilter und Kannen, mit üblichen Preisen, Montage und Einsatz.';
    $json = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG;
    $listed = collect(CategoryPages::GROUPS)->flatMap(fn ($g) => $g[2])->filter(fn ($k) => isset($counts[$k]))->values();
    $ld = ['@context' => 'https://schema.org', '@type' => 'CollectionPage', 'inLanguage' => $isEn ? 'en' : 'de', 'name' => $title, 'url' => $prefix.'/kategorien', 'description' => $description,
        'mainEntity' => ['@type' => 'ItemList', 'numberOfItems' => $listed->count(), 'itemListElement' => $listed->map(fn ($k, $i) => [
            '@type' => 'ListItem', 'position' => $i + 1, 'url' => $prefix.CategoryPages::url($k), 'name' => CategoryPages::text($k)['name']])->all()]];
    $crumbs = ['@context' => 'https://schema.org', '@type' => 'BreadcrumbList', 'itemListElement' => [
        ['@type' => 'ListItem', 'position' => 1, 'name' => $isEn ? 'Home' : 'Startseite', 'item' => $prefix.($isEn ? '' : '/')],
        ['@type' => 'ListItem', 'position' => 2, 'name' => $isEn ? 'Categories' : 'Kategorien', 'item' => $prefix.'/kategorien']]];
@endphp
@extends('layouts.site', ['locale' => app()->getLocale(), 'title' => $title, 'description' => $description])

@push('head')
<link rel="canonical" href="{{ config('wasser.site_url') }}/kategorien">
<meta name="robots" content="index,follow,max-image-preview:large,max-snippet:-1">
@if ($isEn)
<meta name="wm-title-en" content="{{ $title }}">
<meta name="wm-description-en" content="{{ $description }}">
@endif
<meta property="og:title" content="{{ $title }}">
<meta property="og:description" content="{{ $description }}">
<meta property="og:type" content="website">
<meta property="og:url" content="{{ $prefix }}/kategorien">
<meta property="og:site_name" content="WASSER.MARKET">
<meta property="og:locale" content="{{ $isEn ? 'en_US' : 'de_DE' }}">
<meta property="og:image" content="{{ config('wasser.site_url') }}/assets/img/wasser-market-logo.jpg">
<script type="application/ld+json">{!! json_encode($ld, $json) !!}</script>
<script type="application/ld+json">{!! json_encode($crumbs, $json) !!}</script>
@endpush

@section('main')
<main>
<div class="container">
<div class="breadcrumbs"><a href="/">{{ $isEn ? 'Home' : 'Startseite' }}</a> / {{ $isEn ? 'Categories' : 'Kategorien' }}</div>
<div class="page-head">
<h1>{{ $isEn ? 'Water filters by category' : 'Wasserfilter nach Kategorie' }}</h1>
<p class="lead">{{ $isEn ? 'Reverse osmosis, drinking water filters, softeners, shower filters and more: choose a type and see models, prices and what matters when buying.' : 'Umkehrosmose, Trinkwasserfilter, Enthärter, Duschfilter und mehr: Wählen Sie eine Bauart und sehen Sie Modelle, Preise und worauf es beim Kauf ankommt.' }}</p>
</div>
@if ($tasks)
<section class="category-tasks" aria-labelledby="tasks-title">
<h2 id="tasks-title">{{ $isEn ? 'What should be removed from your water?' : 'Was soll aus Ihrem Wasser heraus?' }}</h2>
<p>{{ $isEn ? 'Choose the problem, the catalogue then only shows matching devices.' : 'Wählen Sie das Problem, der Katalog zeigt dann nur passende Geräte.' }}</p>
<div class="category-tasks-grid">
@foreach ($tasks as $task => $n)
@php([$de, $en, $deShort, $enShort] = CategoryPages::TASKS[$task])
<a href="/products?filters={{ $task }}"><b>{{ $isEn ? $en : $de }}</b><span>{{ $isEn ? $enShort : $deShort }}</span><i>{{ $n }} {{ $isEn ? ($n === 1 ? 'device' : 'devices') : ($n === 1 ? 'Gerät' : 'Geräte') }} →</i></a>
@endforeach
</div>
</section>
@endif
@php($groups = collect(CategoryPages::GROUPS)->map(fn ($g) => [$isEn ? $g[1] : $g[0], array_filter($g[2], fn ($k) => isset($counts[$k]))])->filter(fn ($g) => $g[1]))
<div class="category-groups">
@foreach ($groups as $group => [$heading, $keys])
@if ($group === 'ro' || ($group === 'kitchen' && ! isset($groups['ro'])))
<h2 class="category-group-title">{{ $isEn ? 'Drinking water in the kitchen' : 'Trinkwasser in der Küche' }}</h2>
@endif
<section class="category-group category-group-{{ $group }}">
@if (in_array($group, ['ro', 'kitchen'], true))<h3 class="category-subtitle">{{ $heading }}</h3>@else<h2>{{ $heading }}</h2>@endif
<div class="category-rich-grid">
@foreach ($keys as $key)
@include('categories.card')
@endforeach
</div>
</section>
@endforeach
</div>
<p class="meta">{{ $isEn ? 'Usual price: the middle half of the known euro prices, without installation. Individual models can cost less or more.' : 'Üblicher Preis: die mittlere Hälfte der bekannten Europreise, ohne Montage. Einzelne Modelle können günstiger oder teurer sein.' }}</p>
<p><a class="btn" href="/products">{{ $isEn ? 'Full catalogue' : 'Gesamter Katalog' }}</a></p>
</div>
</main>
@endsection
