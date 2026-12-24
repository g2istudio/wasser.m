@php($isEn = app()->getLocale() === 'en')
<section class="section article-products"><div class="container">
<h2>{{ $isEn ? 'Devices for this topic' : 'Geräte zu diesem Thema' }}</h2>
<div class="product-grid">
@foreach ($products as $p)
@include('products.card', ['card' => $p->compareCard()])
@endforeach
</div>
<p>@foreach ($keys as $key)<a class="btn" href="{{ \App\Support\CategoryPages::url($key) }}">{{ \App\Support\CategoryPages::text($key)['name'] }} ({{ $counts[$key] }})</a> @endforeach</p>
</div></section>
