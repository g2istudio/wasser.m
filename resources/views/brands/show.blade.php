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
    $json = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES;
@endphp
@extends('layouts.site', [
    'title' => $brand->name.' – Wasserfilter & Systeme',
    'description' => \Illuminate\Support\Str::limit($text, 300),
])

@push('head')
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
<h1>{{ $brand->name }}</h1>
<p class="lead">{{ $text }}</p>
<p>@if ($brand->country)<span class="badge">{{ \App\Support\BrandGrid::countryName($brand->country) }}</span> @endif
@if ($brand->website)<a href="{{ $brand->website }}" rel="nofollow noopener" target="_blank">Offizielle Website</a>@endif</p>
<div class="product-grid">
@foreach ($products as $product)
@include('products.card', ['card' => $product->compareCard()])
@endforeach
</div>
</div>
</main>
@endsection
