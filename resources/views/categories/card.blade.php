@php
    $t = \App\Support\CategoryPages::text($key);
    $euro = fn ($v) => number_format($v, 0, $isEn ? '.' : ',', $isEn ? ',' : '.');
    $price = $prices[$key] ?? null;
@endphp
<a class="category category-rich" href="{{ \App\Support\CategoryPages::url($key) }}">
<div class="category-top"><div class="icon">@include('categories.icon')</div><span class="category-count">{{ $counts[$key] }} {{ $isEn ? ($counts[$key] === 1 ? 'model' : 'models') : ($counts[$key] === 1 ? 'Modell' : 'Modelle') }}</span></div>
<h3>{{ $t['name'] }}</h3>
<p>{{ $t['short'] }}</p>
<dl>
<div><dt>{{ $isEn ? 'Usual price' : 'Üblicher Preis' }}</dt><dd>@if (! $price){{ $isEn ? 'Too few prices known' : 'Zu wenige Preise bekannt' }}@elseif ($isEn)<b>€{{ $euro($price[0]) }} – €{{ $euro($price[1]) }}</b>@else<b>{{ $euro($price[0]) }} – {{ $euro($price[1]) }} €</b>@endif</dd></div>
<div><dt>{{ $isEn ? 'Installation' : 'Montage' }}</dt><dd>{{ $t['install'] }}</dd></div>
<div><dt>{{ $isEn ? 'Suits' : 'Passt für' }}</dt><dd>{{ $t['for'] }}</dd></div>
</dl>
</a>
