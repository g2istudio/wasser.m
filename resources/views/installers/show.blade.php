@php($site = config('wasser.site_url'))
@extends('layouts.site', [
    'title' => $installer->name.' – Leistungen, Preise und Anfrage | WASSER.MARKET',
    'description' => trim(($installer->sample ? 'Musterprofil ' : '').$installer->name.' in '.$installer->city.': Leistungen, Richtpreise, Einsatzgebiet und kostenlose Anfrage.'),
    'stylesheets' => ['/assets/css/core.css', '/assets/css/content.css'],
])

@push('head')
<link rel="canonical" href="{{ $site }}/professionals/{{ $installer->slug }}">
<meta name="robots" content="{{ $installer->sample ? 'noindex,follow' : 'index,follow' }}">
<script type="application/ld+json">{!! json_encode(array_filter(['@context' => 'https://schema.org', '@type' => 'HomeAndConstructionBusiness', 'name' => $installer->name, 'address' => ['@type' => 'PostalAddress', 'addressLocality' => $installer->city, 'addressRegion' => $installer->region, 'addressCountry' => 'DE'], 'telephone' => $installer->sample ? null : $installer->phone, 'url' => $installer->website, 'areaServed' => $installer->area]), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) !!}</script>
@endpush

@section('main')
<main>
<div class="container">
<div class="breadcrumbs"><a href="/">Startseite</a> / <a href="/professionals" data-de="Profis" data-en="Professionals">Profis</a> / {{ $installer->name }}</div>
<section class="professional-profile-hero">
<div class="professional-profile-photo">@if ($installer->imageUrl())<img src="{{ $installer->imageUrl() }}" alt="{{ $installer->name }}">@endif @if ($installer->sample)<span class="sample-label">Musterprofil</span>@elseif ($installer->verified)<span class="sample-label verified-label">✔ Geprüft</span>@endif</div>
<div>
<span class="professional-type">{{ $installer->type }}</span>
<h1>{{ $installer->name }}</h1>
@if ($installer->rating)<div class="professional-rating professional-profile-rating">★ {{ number_format($installer->rating, 1, ',', '') }} <span>{{ $installer->reviews_count }} {{ $installer->sample ? 'Musterbewertung' : 'Bewertungen' }}</span></div>@endif
@if ($installer->about)<p class="lead">{{ $installer->about }}</p>@endif
<div class="professional-location">📍 {{ $installer->city }}@if ($installer->region), {{ $installer->region }}@endif @if ($installer->area) · <span data-de="Einsatzgebiet" data-en="Service area">Einsatzgebiet</span>: {{ $installer->area }}@endif @if ($installer->radius_km) · bis {{ $installer->radius_km }} km @endif</div>
<div class="directory-specialties">@foreach ($installer->specialties ?? [] as $s)<span>{{ $s }}</span>@endforeach</div>
<p><a class="btn primary" href="#anfrage" data-de="Angebot anfragen" data-en="Request a quote">Angebot anfragen</a> <a class="btn" href="/professionals" data-de="Alle Profis" data-en="All professionals">Alle Profis</a></p>
</div>
</section>
<div class="professional-profile-grid">
<div>
@if ($installer->services)
<section class="panel professional-profile-main"><h2 data-de="Leistungen und Preise" data-en="Services and prices">Leistungen und Preise</h2>
<div class="professional-services"><ul>@foreach ($installer->services as $s)<li><span>{{ $s['name'] ?? '' }}</span><b>{{ $s['price'] ?? '' }}</b></li>@endforeach</ul>@if ($installer->price_note)<small>{{ $installer->price_note }}</small>@endif</div>
</section>
@endif
@include('installers._request-form', ['installer' => $installer])
</div>
<aside>
<div class="panel professional-profile-contact"><h2 data-de="Kontakt" data-en="Contact">Kontakt</h2>
@if ($installer->sample)
<p class="meta" data-de="Musterprofil – bitte nutzen Sie das Anfrageformular." data-en="Sample profile – please use the request form.">Musterprofil – bitte nutzen Sie das Anfrageformular.</p>
@else
@if ($installer->phone)<span>☎ {{ $installer->phone }}</span>@endif
@if ($installer->website)<a href="{{ $installer->website }}" rel="nofollow noopener" target="_blank">🌐 {{ parse_url($installer->website, PHP_URL_HOST) }}</a>@endif
@endif
@if ($installer->hours)<span>🕒 {{ $installer->hours }}</span>@endif
</div>
</aside>
</div>
</div>
</main>
@endsection
