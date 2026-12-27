@php
    use App\Support\FilterCatalog;
    $isEn = app()->getLocale() === 'en';
    $path = '/ersatzfilter/'.$item['slug'];
    $brandNames = implode(', ', array_slice($item['brands'], 0, 3));
    $typeKey = FilterCatalog::typeKey($item['type']);
    $typeName = $isEn ? $item['type_en'] : $item['type'];
    $part = $item['kind'] === 'part';
    $interval = FilterCatalog::interval($item, $isEn);
    $offer = $item['offers'][0] ?? null;
    $n = $item['device_count'];
    $label = $item['name'].($item['number'] && ! str_contains(mb_strtolower($item['name']), mb_strtolower($item['number'])) ? ' ('.$item['number'].')' : '');
    $title = $label.($isEn ? ' for ' : ' für ').$brandNames;
    $priceText = $offer && $offer['price'] !== null ? FilterCatalog::money($offer['price'], $offer['currency'], $isEn) : null;
    $description = $isEn
        ? $label.': fits '.$n.' '.($n === 1 ? 'device' : 'devices').' from '.$brandNames.($interval ? ", change every $interval" : '').($priceText ? ", price found $priceText" : '').'. Matching models and shops at a glance.'
        : $label.': passt in '.$n.' '.($n === 1 ? 'Gerät' : 'Geräte').' von '.$brandNames.($interval ? ", Wechsel alle $interval" : '').($priceText ? ", gefundener Preis $priceText" : '').'. Passende Modelle und Anbieter im Überblick.';
    $crumbs = array_values(array_filter([[$isEn ? 'Home' : 'Startseite', '/'], [$isEn ? 'Replacement filters' : 'Ersatzfilter', '/ersatzfilter'],
        $typeKey ? [FilterCatalog::TYPES[$typeKey][$isEn ? 2 : 1], '/ersatzfilter/typ/'.$typeKey] : null, [$item['name'], $path]]));
    $image = $item['image'] ? asset_url($item['image']) : null;
@endphp
@extends('layouts.site', ['locale' => app()->getLocale(), 'title' => $title, 'description' => \Illuminate\Support\Str::limit($description, 300)])

@push('head')
@include('filters.head', ['index' => FilterCatalog::indexable($item)])
@endpush

@section('main')
<main>
<div class="container filter-pages">
<div class="breadcrumbs">@foreach ($crumbs as [$text, $to])@if ($loop->last){{ $text }}@else<a href="{{ $to }}">{{ $text }}</a> / @endif @endforeach</div>
<section class="wm-panel filter-detail">
<div class="filter-photo">@if ($image)<img src="{{ $image }}" alt="{{ $item['name'] }}" width="320" height="320">@else<span aria-hidden="true">{{ $part ? '⚙' : '◍' }}</span>@endif</div>
<div>
<h1>{{ $item['name'] }}</h1>
<table class="spec-table">
@if ($item['numbers'])<tr><td>{{ $isEn ? 'Article number' : 'Artikelnummer' }}</td><td><b>{{ implode(', ', $item['numbers']) }}</b></td></tr>@endif
@if ($typeName)<tr><td>{{ $isEn ? 'Type' : 'Art' }}</td><td>@if ($typeKey)<a href="/ersatzfilter/typ/{{ $typeKey }}">{{ $typeName }}</a>@else{{ $typeName }}@endif</td></tr>@endif
<tr><td>{{ $isEn ? 'For devices from' : 'Für Geräte von' }}</td><td>@foreach ($item['brands'] as $slug => $brandName)<a href="/ersatzfilter/marke/{{ $slug }}">{{ $brandName }}</a>@if (! $loop->last), @endif @endforeach</td></tr>
@if ($interval)
<tr><td>{{ $isEn ? 'Change interval' : 'Wechselintervall' }}</td><td>{{ $isEn ? 'every' : 'alle' }} {{ $interval }}</td></tr>
@elseif (! $part && $item['type'] !== 'Salz')
<tr><td>{{ $isEn ? 'Change interval' : 'Wechselintervall' }}</td><td class="care-weak">{{ $isEn ? 'not stated by the manufacturer' : 'keine Herstellerangabe' }}</td></tr>
@endif
@if ($item['per_year'] && ! $part)<tr><td>{{ $isEn ? 'Cost per year' : 'Kosten pro Jahr' }}</td><td>{{ $isEn ? 'about' : 'rund' }} {{ \App\Support\Tco::eur((float) $item['per_year'], 0) }}</td></tr>@endif
</table>
</div>
</section>
<section class="wm-panel">
<h2>{{ $isEn ? 'Prices and shops' : 'Preise und Anbieter' }}</h2>
@if ($item['offers'])
<ul class="filter-offers">
@foreach ($item['offers'] as $o)
<li><span>{{ $o['host'] }}@if ($o['pack'] > 1)<small>{{ $isEn ? 'pack of' : 'Packung mit' }} {{ $o['pack'] }}</small>@endif</span>
@if ($o['price'] !== null)<strong>{{ FilterCatalog::money($o['price'], $o['currency'], $isEn) }}</strong>@else<small>{{ $isEn ? 'Price not published' : 'Preis nicht veröffentlicht' }}</small>@endif
<a class="btn small" href="{{ $o['url'] }}" rel="nofollow noopener" target="_blank">{{ $isEn ? 'To the supplier' : 'Zum Anbieter' }}</a></li>
@endforeach
</ul>
@if ($item['checked'])<p class="wm-note">{{ $isEn ? 'Last checked on' : 'Zuletzt geprüft am' }} {{ \Illuminate\Support\Carbon::parse($item['checked'])->format('d.m.Y') }}. {{ $isEn ? 'Shop prices may change, shipping is not included.' : 'Preise können sich beim Händler ändern, Versand ist nicht enthalten.' }}</p>@endif
@else
<p>{{ $isEn ? 'We have not found a shop with a price yet.' : 'Wir haben noch keinen Anbieter mit Preis gefunden.' }}</p>
@endif
</section>
<section class="wm-panel">
<h2>{{ $isEn ? "Fits $n ".($n === 1 ? 'device' : 'devices') : "Passt in $n ".($n === 1 ? 'Gerät' : 'Geräte') }}</h2>
<ul class="filter-fits">
@foreach ($devices as $d)
<li><a href="/products/{{ $d['slug'] }}"><img src="{{ asset_url($d['image']) }}" alt="" loading="lazy" width="56" height="56"><span><b>{{ $d['full'] }}</b><small>{{ $isEn ? $d['category_en'] : $d['category'] }}</small></span></a></li>
@endforeach
</ul>
<p class="wm-note">{{ $isEn ? 'Listed are the devices in our database for which the manufacturer or a shop names this part. Compare the article number on your old part before you buy.' : 'Genannt sind die Geräte aus unserer Datenbank, für die der Hersteller oder ein Händler dieses Teil angibt. Vergleichen Sie vor dem Kauf die Nummer auf Ihrem alten Teil.' }}</p>
</section>
@if ($also->isNotEmpty())
<section class="section">
<h2>{{ $isEn ? 'Other filters for these devices' : 'Weitere Filter für diese Geräte' }}</h2>
<ul class="filter-list">
@foreach ($also as $item)
@include('filters.card')
@endforeach
</ul>
</section>
@endif
@include('filters.finder', ['brandSlug' => array_key_first($devices->pluck('brand_name', 'brand')->all())])
</div>
</main>
@endsection
