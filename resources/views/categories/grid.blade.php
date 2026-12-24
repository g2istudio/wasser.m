<div class="category-grid">
@foreach ($counts as $key => $n)
@php($t = \App\Support\CategoryPages::text($key))
<a class="category" href="{{ \App\Support\CategoryPages::url($key) }}"><div class="icon">{{ \App\Support\CategoryPages::all()[$key]['icon'] }}</div><h3>{{ $t['name'] }}</h3><p>{{ $t['short'] }}</p><p class="meta">{{ $n }} {{ app()->getLocale() === 'en' ? ($n === 1 ? 'model' : 'models') : ($n === 1 ? 'Modell' : 'Modelle') }}</p></a>
@endforeach
</div>
