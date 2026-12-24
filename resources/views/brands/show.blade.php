@php
    $site = config('wasser.site_url');
    $canonical = $site.'/brands/'.$brand->slug;
    $text = $brand->description('de') ?: $brand->name.': '.$products->count().' '.($products->count() === 1 ? 'Wasseraufbereitungs-System' : 'Wasseraufbereitungs-Systeme').' mit Herstellerdaten auf Wasser.Market.';
    $ld = array_filter([
        '@context' => 'https://schema.org',
        '@type' => 'Brand',
        'name' => $brand->name,
        'url' => $canonical,
        'sameAs' => $brand->website ?: null,
        'description' => $text,
    ]);
    $en = $brand->description_en ?: null;
    $json = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG;
@endphp
@extends('layouts.site', [
    'title' => $brand->name.' – Wasserfilter & Systeme',
    'description' => \Illuminate\Support\Str::limit($text, 300),
])

@push('head')
<meta name="wm-description-en" content="{{ \App\Support\EnglishText::brand($brand) }}">
<link rel="canonical" href="{{ $canonical }}">
<meta name="robots" content="index,follow">
<meta property="og:title" content="{{ $brand->name }}">
<meta property="og:url" content="{{ $canonical }}">
<script type="application/ld+json">{!! json_encode($ld, $json) !!}</script>
@endpush

@section('main')
<main>
<div class="container">
<div class="breadcrumbs"><a href="/">Home</a> / <a href="/brands">Marken</a> / {{ $brand->name }}</div>
@if ($logo = \App\Support\BrandLogo::url($brand))<img class="brand-page-logo" src="{{ $logo }}" alt="{{ $brand->name }} Logo">@endif
<h1>{{ $brand->name }}</h1>
<p class="lead"@if ($en) data-de="{{ $text }}" data-en="{{ $en }}"@endif>{{ $text }}</p>
<p>@if ($brand->country)<span class="badge">{{ \App\Support\BrandGrid::countryName($brand->country) }}</span> @endif
@if ($brand->website)<a href="{{ $brand->website }}" rel="nofollow noopener" target="_blank">Offizielle Website</a>@endif</p>
<div class="product-grid">
@foreach ($products as $product)
@include('products.card', ['card' => $product->compareCard()])
@endforeach
</div>
</div>
<div class="container"><p class="meta"><a href="/brand-portal/register?brand={{ $brand->slug }}" rel="nofollow" data-de="Sie vertreten diese Marke? Profil und Produkte selbst pflegen" data-en="Do you represent this brand? Manage its profile and products">Sie vertreten diese Marke? Profil und Produkte selbst pflegen</a></p></div>
</main>
@endsection
