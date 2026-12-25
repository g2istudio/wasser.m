<div class="category-grid">
{{-- short version for the home page and 404; /kategorien itself shows categories.card in groups --}}
@foreach (collect(\App\Support\CategoryPages::GROUPS)->flatMap(fn ($g) => $g[2])->reject(fn ($k) => $k === 'membranen-komponenten' || ! isset($counts[$k])) as $key)
@php($n = $counts[$key])
@php($t = \App\Support\CategoryPages::text($key))
<a class="category" href="{{ \App\Support\CategoryPages::url($key) }}"><div class="icon">@include('categories.icon')</div><h3>{{ $t['name'] }}</h3><p>{{ $t['short'] }}</p><p class="meta">{{ $n }} {{ app()->getLocale() === 'en' ? ($n === 1 ? 'model' : 'models') : ($n === 1 ? 'Modell' : 'Modelle') }}</p></a>
@endforeach
</div>
