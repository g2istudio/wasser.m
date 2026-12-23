@php
    $site = config('wasser.site_url');
    $canonical = $site.'/products/'.$product->slug;
    $name = $product->fullName();
    $img = $product->imageUrl();
    $imgAbs = $img && ! str_starts_with($img, 'http') ? $site.$img : ($img && str_starts_with($img, url('/')) ? $site.parse_url($img, PHP_URL_PATH) : $img);
    $category = $product->category?->name_de ?? $product->category_label;
    $summary = $product->summary ?: trim($name.' ist ein System aus der Kategorie '.$category.'.');
    $price = $product->price ? $product->money($product->price) : 'Preis auf Anfrage';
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
    $crumbs = ['@context' => 'https://schema.org', '@type' => 'BreadcrumbList', 'itemListElement' => [
        ['@type' => 'ListItem', 'position' => 1, 'name' => 'Startseite', 'item' => $site.'/'],
        ['@type' => 'ListItem', 'position' => 2, 'name' => 'Produkte', 'item' => $site.'/products'],
        ['@type' => 'ListItem', 'position' => 3, 'name' => $name, 'item' => $canonical],
    ]];
    $json = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG;
@endphp
@extends('layouts.site', [
    'title' => $name.' – Daten & technische Angaben',
    'description' => \Illuminate\Support\Str::limit($summary, 300),
])

@push('head')
<link rel="canonical" href="{{ $canonical }}">
<meta name="robots" content="index,follow,max-image-preview:large,max-snippet:-1">
<meta property="og:title" content="{{ $name }}">
<meta property="og:description" content="{{ \Illuminate\Support\Str::limit($summary, 200) }}">
<meta property="og:type" content="product">
<meta property="og:url" content="{{ $canonical }}">
@if ($imgAbs)
<meta property="og:image" content="{{ $imgAbs }}">
<meta name="twitter:image" content="{{ $imgAbs }}">
@endif
<script type="application/ld+json">{!! json_encode($ld, $json) !!}</script>
<script type="application/ld+json">{!! json_encode($crumbs, $json) !!}</script>
@endpush

@section('main')
<main>
<div class="container">
<div class="breadcrumbs"><a href="/">Home</a> / <a href="/products">Produkte</a> / {{ $product->name }}</div>
<section class="device-layout">
<div class="device-photo">@if ($img)<img alt="{{ $name }}" src="{{ $img }}" loading="eager">@endif</div>
<div class="device-info">
@if ($product->brand && ($logo = \App\Support\BrandLogo::url($product->brand)))
<a href="/brands/{{ $product->brand->slug }}"><img src="{{ $logo }}" alt="{{ $product->brand->name }} Logo" loading="lazy" style="display:block;max-width:180px;max-height:75px;margin-bottom:12px"></a>
@endif
@if ($category)<span class="badge">{{ $category }}</span>@endif
<h1>{{ $name }}</h1>
<p class="lead">{{ $summary }}</p>
<div class="price">{{ $price }}</div>
@if (preg_match("#^https?://#", (string) $product->source_url))
<p><a class="btn primary" href="{{ $product->source_url }}" target="_blank" rel="nofollow noopener">Offizielle Produktseite ↗</a></p>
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
<tr><td @if ($en) data-de="{{ $label }}" data-en="{{ $en }}"@endif>{{ $label }}</td><td @if (is_string($value) && $text !== trim($value)) data-de="{{ $text }}" data-en="{{ $value }}"@endif>{{ $text }}</td></tr>
@endforeach
</table>
@endif
<h2>Beschreibung</h2>
<p>{{ $summary }}</p>
<h2>Datenhinweis</h2>
<p>Technische Angaben stammen von der verlinkten offiziellen Herstellerquelle. Varianten und Verfügbarkeit können sich ändern.</p>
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
