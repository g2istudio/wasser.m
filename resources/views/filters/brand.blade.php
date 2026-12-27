@php
    $isEn = app()->getLocale() === 'en';
    $path = '/ersatzfilter/marke/'.$brand['slug'];
    $filters = $own->where('kind', 'filter')->count();
    $parts = $own->count() - $filters;
    $title = $isEn ? "{$brand['name']} replacement filters and spare parts" : "{$brand['name']} Ersatzfilter und Ersatzteile";
    $what = $isEn ? array_filter([$filters ? $filters.' '.($filters === 1 ? 'filter' : 'filters') : null, $parts ? $parts.' '.($parts === 1 ? 'spare part' : 'spare parts') : null])
        : array_filter([$filters ? "$filters Filter" : null, $parts ? $parts.' '.($parts === 1 ? 'Ersatzteil' : 'Ersatzteile') : null]);
    $n = $devices->count();
    $words = $isEn ? ['filter' => ['filter', 'filters'], 'part' => ['part', 'parts']] : ['filter' => ['Filter', 'Filter'], 'part' => ['Teil', 'Teile']];
    $count = fn (int $many, string $kind) => $many ? $many.' '.$words[$kind][$many === 1 ? 0 : 1] : null;
    $description = $isEn ? implode(' and ', $what)." for $n {$brand['name']} ".($n === 1 ? 'device' : 'devices').': which cartridge fits which model, change intervals, article numbers and prices.'
        : implode(' und ', $what)." für $n ".($n === 1 ? 'Gerät' : 'Geräte')." von {$brand['name']}: welche Kartusche in welches Modell passt, Wechselintervalle, Artikelnummern und Preise.";
    $crumbs = [[$isEn ? 'Home' : 'Startseite', '/'], [$isEn ? 'Replacement filters' : 'Ersatzfilter', '/ersatzfilter'], [$brand['name'], $path]];
@endphp
@extends('layouts.site', ['locale' => app()->getLocale(), 'title' => $title, 'description' => $description])

@push('head')
@include('filters.head', ['index' => true])
@endpush

@section('main')
<main>
<div class="container filter-pages">
<div class="breadcrumbs"><a href="/">{{ $isEn ? 'Home' : 'Startseite' }}</a> / <a href="/ersatzfilter">{{ $isEn ? 'Replacement filters' : 'Ersatzfilter' }}</a> / {{ $brand['name'] }}</div>
<div class="page-head">
<h1>{{ $title }}</h1>
<p class="lead">{{ $description }}</p>
</div>
<section class="section">
<h2>{{ $isEn ? 'Which filter fits which model?' : 'Welcher Filter passt in welches Modell?' }}</h2>
<div class="filter-devices">
@foreach ($devices as $d)
<details class="filter-model" @if ($n <= 3) open @endif>
<summary><img src="{{ asset_url($d['image']) }}" alt="" loading="lazy" width="48" height="48"><span><b>{{ $d['name'] }}</b><small>{{ implode(' · ', array_filter([$isEn ? $d['category_en'] : $d['category'], $count(count($d['filters']), 'filter'), $count(count($d['parts']), 'part')])) }}</small></span></summary>
<ul>
@foreach ([...$d['filters'], ...$d['parts']] as $slug)
<li><a href="/ersatzfilter/{{ $slug }}">{{ $items[$slug]['name'] }}</a>@if ($items[$slug]['number']) <small>{{ $items[$slug]['number'] }}</small>@endif</li>
@endforeach
</ul>
<p><a class="btn small" href="/ersatzfilter?geraet={{ $d['slug'] }}#ergebnis">{{ $isEn ? 'With prices and intervals' : 'Mit Preisen und Intervallen' }}</a> <a class="btn small" href="/products/{{ $d['slug'] }}">{{ $isEn ? 'Device data' : 'Daten zum Gerät' }}</a></p>
</details>
@endforeach
</div>
</section>
<section class="section">
<h2>{{ $isEn ? 'All filters and parts' : 'Alle Filter und Teile' }}</h2>
<ul class="filter-list">
@foreach ($own->sortBy([['kind', 'asc'], ['device_count', 'desc'], ['name', 'asc']]) as $item)
@include('filters.card')
@endforeach
</ul>
</section>
<p><a href="/brands/{{ $brand['slug'] }}">{{ $isEn ? 'All devices from' : 'Alle Geräte von' }} {{ $brand['name'] }}</a></p>
</div>
</main>
@endsection
