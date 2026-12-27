{{-- One filter in a list: $item of App\Support\FilterCatalog. --}}
@php
    $isEn = app()->getLocale() === 'en';
    $interval = \App\Support\FilterCatalog::interval($item, $isEn);
    $offer = $item['offers'][0] ?? null;
@endphp
<li class="filter-card">
<a href="/ersatzfilter/{{ $item['slug'] }}">
<span class="care-photo">@if ($item['image'])<img src="{{ asset_url($item['image']) }}" alt="" loading="lazy" width="76" height="76">@else<span aria-hidden="true">{{ $item['kind'] === 'part' ? '⚙' : '◍' }}</span>@endif</span>
<span class="filter-card-text"><b>{{ $item['name'] }}</b>
<small>{{ implode(', ', array_slice($item['brands'], 0, 3)) }}@if ($item['number']) · {{ $isEn ? 'Item no.' : 'Art.-Nr.' }} {{ $item['number'] }}@endif</small>
<small>{{ $isEn ? 'Fits '.$item['device_count'].' '.($item['device_count'] === 1 ? 'device' : 'devices') : 'Passt in '.$item['device_count'].' '.($item['device_count'] === 1 ? 'Gerät' : 'Geräte') }}@if ($interval) · {{ $isEn ? 'change every' : 'Wechsel alle' }} {{ $interval }}@endif</small></span>
<strong>@if ($offer && $offer['price'] !== null){{ \App\Support\FilterCatalog::money($offer['price'], $offer['currency'], $isEn) }}@if ($offer['pack'] > 1)<small>{{ $isEn ? 'pack of' : 'Packung mit' }} {{ $offer['pack'] }}</small>@endif @else<small>{{ $isEn ? 'no price' : 'ohne Preis' }}</small>@endif</strong>
</a>
</li>
