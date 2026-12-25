@php use App\Support\CategoryPages; @endphp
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
@foreach ($groups as $group => [$title, $keys])
@if ($group === 'ro' || ($group === 'kitchen' && ! isset($groups['ro'])))
<h2 class="category-group-title">{{ $isEn ? 'Drinking water in the kitchen' : 'Trinkwasser in der Küche' }}</h2>
@endif
<section class="category-group category-group-{{ $group }}">
@if (in_array($group, ['ro', 'kitchen'], true))<h3 class="category-subtitle">{{ $title }}</h3>@else<h2>{{ $title }}</h2>@endif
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
