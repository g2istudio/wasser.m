@php
    $site = config('wasser.site_url');
    $canonical = $site.'/products/'.$product->slug;
    $name = $product->fullName();
    $img = $product->imageUrl();
    $imgAbs = $img && ! str_starts_with($img, 'http') ? $site.$img : ($img && str_starts_with($img, url('/')) ? $site.parse_url($img, PHP_URL_PATH) : $img);
    $category = $product->category?->name_de ?? $product->category_label;
    $summary = $product->summary ?: trim($name.' ist ein System aus der Kategorie '.$category.'.');
    $summaryEn = $product->summary ? $product->englishSummary() : trim($name.' is a system in the category '.($product->category?->name_en ?? $product->category_label).'.');
    $price = $product->price ? (($product->extra['link_import']['price_from'] ?? false) ? 'ab ' : '').$product->money($product->price) : 'Preis auf Anfrage';
    $ld = array_filter([
        '@context' => 'https://schema.org',
        '@type' => 'Product',
        '@id' => $canonical.'#product',
        'name' => $name,
        'image' => $imgAbs,
        'brand' => ['@type' => 'Brand', 'name' => $product->brand_name],
        'category' => $category,
        'description' => $summary,
        'url' => $canonical,
        'offers' => $product->price ? ['@type' => 'Offer', 'price' => $product->price, 'priceCurrency' => $product->currency] : null,
    ]);
    $pageKey = \App\Support\CategoryPages::forProduct($product);  // landing page of the category
    $pages = \App\Support\CategoryPages::all();
    $crumbs = ['@context' => 'https://schema.org', '@type' => 'BreadcrumbList', 'itemListElement' => [
        ['@type' => 'ListItem', 'position' => 1, 'name' => 'Startseite', 'item' => $site.'/'],
        ['@type' => 'ListItem', 'position' => 2, 'name' => 'Produkte', 'item' => $site.'/products'],
        ...($pageKey ? [['@type' => 'ListItem', 'position' => 3, 'name' => $pages[$pageKey]['de']['name'], 'item' => $site.\App\Support\CategoryPages::url($pageKey)]] : []),
        ['@type' => 'ListItem', 'position' => $pageKey ? 4 : 3, 'name' => $name, 'item' => $canonical],
    ]];
    $linkHost = $product->extra['link_import']['host'] ?? null;  // read from a shop page (/compare)
    $json = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG;
@endphp
@extends('layouts.site', [
    'title' => $name.' – Daten & technische Angaben',
    'description' => \Illuminate\Support\Str::limit($summary, 300),
])

@push('head')
<meta name="wm-description-en" content="{{ \App\Support\EnglishText::product($product) }}">
<link rel="canonical" href="{{ $canonical }}">
<meta name="robots" content="{{ $product->needs_check ? 'noindex,nofollow' : 'index,follow,max-image-preview:large,max-snippet:-1' }}">
<meta property="og:title" content="{{ $name }}">
<meta property="og:description" content="{{ \Illuminate\Support\Str::limit($summary, 200) }}">
<meta property="og:type" content="product">
<meta property="og:url" content="{{ $canonical }}">
@if ($imgAbs)
<meta property="og:image" content="{{ $imgAbs }}">
<meta name="twitter:image" content="{{ $imgAbs }}">
@endif
@if (! $product->needs_check)
<script type="application/ld+json">{!! json_encode($ld, $json) !!}</script>
@endif
<script type="application/ld+json">{!! json_encode($crumbs, $json) !!}</script>
@endpush

@section('main')
<main>
<div class="container">
<div class="breadcrumbs"><a href="/">Home</a> / <a href="/products">Produkte</a> / @if ($pageKey)<a href="{{ \App\Support\CategoryPages::url($pageKey) }}" data-de="{{ $pages[$pageKey]['de']['name'] }}" data-en="{{ $pages[$pageKey]['en']['name'] }}">{{ $pages[$pageKey]['de']['name'] }}</a> / @endif{{ $product->name }}</div>
<section class="device-layout">
<div class="device-photo">@if ($img)<img alt="{{ $name }}" src="{{ $img }}" loading="eager">@endif</div>
<div class="device-info">
@if ($product->brand && ($logo = \App\Support\BrandLogo::url($product->brand)))
{!! \App\Support\BrandLogo::productLink($product->brand, $logo) !!}
@endif
@if ($category)<span class="badge">{{ $category }}</span>@endif
<h1>{{ $name }}</h1>
<p class="lead" @if ($summaryEn) data-de="{{ $summary }}" data-en="{{ $summaryEn }}"@endif>{{ $summary }}</p>
<div class="price">{{ $price }}</div>
@if ($product->needs_check)
<p class="unverified-note"><b data-de="Noch nicht geprüft." data-en="Not verified yet.">Noch nicht geprüft.</b> <span data-de="Die Angaben wurden automatisch von der Seite {{ $linkHost }} übernommen." data-en="The data was taken automatically from the page {{ $linkHost }}.">Die Angaben wurden automatisch von der Seite {{ $linkHost }} übernommen.</span></p>
@elseif (preg_match("#^https?://#", (string) $product->source_url))
<p><a class="btn primary" href="{{ $product->source_url }}" target="_blank" rel="nofollow noopener">@if ($linkHost)<span data-de="Zur Produktseite" data-en="Go to the product page">Zur Produktseite</span>@else{{ 'Offizielle Produktseite' }}@endif ↗</a></p>
@endif
</div>
</section>
<div class="content-grid">
<section class="panel">
@if ($specs = \App\Support\SpecLabels::visible($product->specs))
<h2>Technische Daten</h2>
<table class="spec-table">
@foreach ($specs as $key => $value)
@php($text = \App\Support\SpecLabels::value($value))
@php($label = \App\Support\SpecLabels::labelFor((string) $key, $value))
@php($en = \App\Support\SpecLabels::english($key))
<tr><td @if ($en) data-de="{{ $label }}" data-en="{{ $en }}"@endif>{{ $label }}</td><td @if ($enValue = \App\Support\SpecLabels::englishValue($text) ?? (is_string($value) && $text !== trim($value) ? $value : null)) data-de="{{ $text }}" data-en="{{ $enValue }}"@endif>{{ $text }}</td></tr>
@endforeach
</table>
@endif
<h2>Beschreibung</h2>
<p @if ($summaryEn) data-de="{{ $summary }}" data-en="{{ $summaryEn }}"@endif>{{ $summary }}</p>
<h2>Datenhinweis</h2>
@if ($linkHost)
<p><span data-de="Technische Angaben stammen von der Produktseite auf {{ $linkHost }}. Varianten und Verfügbarkeit können sich ändern." data-en="Technical data comes from the product page on {{ $linkHost }}. Variants and availability may change.">Technische Angaben stammen von der Produktseite auf {{ $linkHost }}. Varianten und Verfügbarkeit können sich ändern.</span></p>
@else
<p>Technische Angaben stammen von der verlinkten offiziellen Herstellerquelle. Varianten und Verfügbarkeit können sich ändern.</p>
@endif
</section>
<aside>
<div class="panel">
<h3>Einordnung</h3>
<table class="spec-table">
<tr><td>Marke</td><td>@if ($product->brand)<a href="/brands/{{ $product->brand->slug }}">{{ $product->brand->name }}</a>@else{{ $product->brand_name }}@endif</td></tr>
@if ($category)<tr><td>Kategorie</td><td>{{ $category }}</td></tr>@endif
<tr><td>Preisstatus</td><td>{{ $price }}</td></tr>
</table>
</div>
</aside>
</div>
{!! $knowledgeLinks ?? '' !!}
</div>
@include('products.extras')
</main>
@endsection
