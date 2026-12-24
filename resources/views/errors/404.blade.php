@php($isEn = app()->getLocale() === 'en')
@extends('layouts.site', ['locale' => app()->getLocale(), 'title' => 'Seite nicht gefunden | WASSER.MARKET'])

@push('head')
<meta name="robots" content="noindex,follow">
@endpush

@section('main')
<main>
<div class="container">
<div class="page-head">
<h1>{{ $isEn ? 'This page does not exist' : 'Diese Seite gibt es nicht' }}</h1>
<p class="lead">{{ $isEn ? 'The address may be mistyped, or the product is no longer listed. Search for a model or pick a category.' : 'Vielleicht ist die Adresse falsch geschrieben oder das Produkt nicht mehr gelistet. Suchen Sie ein Modell oder wählen Sie eine Kategorie.' }}</p>
<div class="searchbar"><input autocomplete="off" class="product-search" placeholder="{{ $isEn ? 'Search product, model or manufacturer' : 'Produkt, Modell oder Hersteller suchen' }}"><button class="btn primary">{{ $isEn ? 'Search' : 'Suchen' }}</button></div>
</div>
@include('categories.grid', ['counts' => \App\Support\CategoryPages::counts()])
<p><a class="btn" href="/products">{{ $isEn ? 'Full catalogue' : 'Gesamter Katalog' }}</a> <a class="btn" href="/">{{ $isEn ? 'Home page' : 'Zur Startseite' }}</a></p>
</div>
</main>
@endsection
