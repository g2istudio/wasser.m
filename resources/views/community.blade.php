@php($isEn = app()->getLocale() === 'en')
@extends('layouts.site', ['locale' => app()->getLocale(), 'title' => 'Erfahrungen mit Wasserfiltern: Bewertungen von Nutzern | WASSER.MARKET', 'description' => 'Geprüfte Bewertungen zu Wasserfiltern und Umkehrosmoseanlagen lesen, eigene Erfahrungen teilen und Fachbetriebe für die Installation finden.'])

@push('head')
<link rel="canonical" href="{{ config('wasser.site_url') }}/community">
<meta name="robots" content="index,follow,max-image-preview:large,max-snippet:-1">
@endpush

@section('main')
<main>
<div class="container">
<div class="breadcrumbs"><a href="/">{{ $isEn ? 'Home' : 'Startseite' }}</a> / Community</div>
<div class="page-head">
<h1>{{ $isEn ? 'Experiences with water filters' : 'Erfahrungen mit Wasserfiltern' }}</h1>
<p class="lead">{{ $isEn ? 'Reviews from people who use the devices at home. Each one is read by us before it appears, and we do not publish invented reviews.' : 'Bewertungen von Menschen, die die Geräte zu Hause nutzen. Wir lesen jede, bevor sie erscheint, und veröffentlichen keine erfundenen Bewertungen.' }}</p>
</div>
<section class="section"><div class="content-grid">
<div class="panel">
<h2 style="margin-top:0">{{ $isEn ? 'Latest reviews' : 'Neueste Bewertungen' }}@if ($total) ({{ $total }})@endif</h2>
@if ($reviews->isEmpty())
<p>{{ $isEn ? 'There are no published reviews yet. Yours can be the first.' : 'Es gibt noch keine veröffentlichten Bewertungen. Ihre kann die erste sein.' }}</p>
@else
@include('partials.reviews')
@endif
</div>
<aside class="panel">
<h2 style="margin-top:0">{{ $isEn ? 'Write a review' : 'Bewertung schreiben' }}</h2>
<p>{{ $isEn ? 'Open the page of your device and choose “Write a review”. You can rate it, describe your experience and add photos.' : 'Öffnen Sie die Seite Ihres Geräts und wählen Sie „Bewertung schreiben“. Sie können Noten vergeben, Ihre Erfahrung beschreiben und Fotos hinzufügen.' }}</p>
<p><a class="btn primary" href="/products">{{ $isEn ? 'Find my device' : 'Mein Gerät finden' }}</a></p>
</aside>
</div></section>
<section class="section" id="professionals"><div class="panel">
<h2 style="margin-top:0">{{ $isEn ? 'Help with installation' : 'Hilfe bei der Installation' }}</h2>
<p>{{ $isEn ? 'Describe what you want to install and where. Businesses can also register here.' : 'Beschreiben Sie, was Sie wo einbauen möchten. Fachbetriebe können sich hier auch eintragen.' }}</p>
<p><a class="btn" href="/professionals">{{ $isEn ? 'Find installers' : 'Fachbetriebe finden' }}</a></p>
</div></section>
<section class="section"><h2>{{ $isEn ? 'Good to know before you buy' : 'Vor dem Kauf gut zu wissen' }}</h2>
@include('partials.guides')
</section>
</div>
</main>
@endsection
