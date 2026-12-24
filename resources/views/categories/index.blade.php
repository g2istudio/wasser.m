@php($isEn = app()->getLocale() === 'en')
@extends('layouts.site', ['locale' => app()->getLocale(), 'title' => 'Wasserfilter-Kategorien im Überblick | WASSER.MARKET', 'description' => 'Alle Arten von Wasserfiltern im Überblick: Umkehrosmose, Trinkwasserfilter, Enthärter, Duschfilter, Kannenfilter und mehr, mit Modellen, Preisen und Kaufkriterien.'])

@push('head')
<link rel="canonical" href="{{ config('wasser.site_url') }}/kategorien">
<meta name="robots" content="index,follow">
@endpush

@section('main')
<main>
<div class="container">
<div class="breadcrumbs"><a href="/">{{ $isEn ? 'Home' : 'Startseite' }}</a> / {{ $isEn ? 'Categories' : 'Kategorien' }}</div>
<div class="page-head">
<h1>{{ $isEn ? 'Water filters by category' : 'Wasserfilter nach Kategorie' }}</h1>
<p class="lead">{{ $isEn ? 'Reverse osmosis, drinking water filters, softeners, shower filters and more: choose a type and see models, prices and what matters when buying.' : 'Umkehrosmose, Trinkwasserfilter, Enthärter, Duschfilter und mehr: Wählen Sie eine Bauart und sehen Sie Modelle, Preise und worauf es beim Kauf ankommt.' }}</p>
</div>
@include('categories.grid', ['counts' => $counts])
<p><a class="btn" href="/products">{{ $isEn ? 'Full catalogue' : 'Gesamter Katalog' }}</a></p>
</div>
</main>
@endsection
