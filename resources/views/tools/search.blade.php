@php
    $site = config('wasser.site_url');
    $in = $data['input'];
    $filtered = request()->query() !== [];
    $catModels = \App\Models\Category::orderBy('sort')->get()->keyBy('slug');
    $url = fn (array $change) => '/suche?'.http_build_query(array_filter(array_merge(request()->query(), $change), fn ($v) => $v !== null && $v !== [] && $v !== ''));
@endphp
@extends('layouts.site', [
    'title' => ($in['q'] !== '' ? '„'.$in['q'].'“ – ' : '').'Wasserfilter nach Eigenschaften finden | WASSER.MARKET',
    'description' => 'Wasserfilter und Umkehrosmoseanlagen nach Eigenschaften filtern: Kategorie, Marke, Preis, Remineralisierung, tanklos, Heißwasser, Zertifikate.',
])

@push('head')
<meta name="wm-description-en" content="Filter water filters and reverse osmosis systems by category, brand, price, remineralisation, tankless design, hot water and certificates.">
<link rel="canonical" href="{{ $site }}/suche">
<meta name="robots" content="{{ $filtered ? 'noindex,follow' : 'index,follow' }}">
@endpush

@section('main')
<main>
<div class="container">
<div class="breadcrumbs"><a href="/">Home</a> / <span data-de="Suche" data-en="Search">Suche</span></div>
<div class="page-head">
<h1 data-de="Geräte nach Eigenschaften finden" data-en="Find devices by features">Geräte nach Eigenschaften finden</h1>
</div>
<form method="get" action="/suche" id="searchForm" class="search-layout">
<aside class="wm-panel wm-form">
<label><span data-de="Suchbegriff" data-en="Search term">Suchbegriff</span><input type="search" name="q" value="{{ $in['q'] }}" placeholder="z. B. tanklos, Waterdrop, PFAS"></label>
<div class="facet"><h4 data-de="Eigenschaften" data-en="Features">Eigenschaften</h4>
@foreach (\App\Services\CatalogSearch::FLAG_LABELS as $key => [$de, $en])
@php($n = $data['facets']['f'][$key] ?? 0)
@if ($n || in_array($key, $in['flags'], true))
<label><span style="color:inherit"><input type="checkbox" name="f[]" value="{{ $key }}" @checked(in_array($key, $in['flags'], true))> <span style="color:inherit" data-de="{{ $de }}" data-en="{{ $en }}">{{ $de }}</span></span><span>{{ $n }}</span></label>
@endif
@endforeach
</div>
<div class="facet"><h4 data-de="Kategorie" data-en="Category">Kategorie</h4>
@foreach ($catModels as $slug => $c)
@php($n = $data['facets']['cat'][$slug] ?? 0)
@if ($n || in_array($slug, $in['cats'], true))
<label><span style="color:inherit"><input type="checkbox" name="cat[]" value="{{ $slug }}" @checked(in_array($slug, $in['cats'], true))> <span style="color:inherit" data-de="{{ $c->name_de }}" data-en="{{ $c->name_en }}">{{ $c->name_de }}</span></span><span>{{ $n }}</span></label>
@endif
@endforeach
</div>
<div class="facet"><h4 data-de="Preis bis" data-en="Price up to">Preis bis</h4>
<label><span style="color:inherit"><input type="radio" name="price_max" value="" @checked($in['priceMax'] === null)> <span style="color:inherit" data-de="Alle" data-en="Any">Alle</span></span></label>
@foreach ($data['facets']['price'] as $step => $n)
<label><span style="color:inherit"><input type="radio" name="price_max" value="{{ $step }}" @checked($in['priceMax'] == $step)> {{ number_format($step, 0, ',', '.') }} €</span><span>{{ $n }}</span></label>
@endforeach
</div>
<div class="facet"><h4 data-de="Marke" data-en="Brand">Marke</h4>
<div style="max-height:260px;overflow:auto">
@foreach ($data['facets']['brand'] as $brand => $n)
<label><span style="color:inherit"><input type="checkbox" name="brand[]" value="{{ $brand }}" @checked(in_array($brand, $in['brands'], true))> {{ $brand }}</span><span>{{ $n }}</span></label>
@endforeach
</div>
</div>
<noscript><button class="btn primary" type="submit">Filtern</button></noscript>
@if ($filtered)<p><a href="/suche" data-de="Alle Filter zurücksetzen" data-en="Reset all filters">Alle Filter zurücksetzen</a></p>@endif
</aside>
<section>
<div style="display:flex;justify-content:space-between;align-items:center;gap:12px;margin-bottom:12px;flex-wrap:wrap">
<strong>{{ $data['results']->count() }} <span data-de="Geräte" data-en="devices">Geräte</span></strong>
<label class="wm-form" style="margin:0"><select name="sort" style="margin:0">
@foreach (['relevance' => ['Beste Datenlage', 'Best data'], 'price_asc' => ['Preis aufsteigend', 'Price ascending'], 'price_desc' => ['Preis absteigend', 'Price descending'], 'newest' => ['Neueste', 'Newest']] as $k => [$de, $en])
<option value="{{ $k }}" @selected($in['sort'] === $k) data-de="{{ $de }}" data-en="{{ $en }}">{{ $de }}</option>
@endforeach
</select></label>
</div>
@if ($contaminants)
<p class="search-topics"><span data-de="Mehr zum Thema" data-en="More on this topic">Mehr zum Thema</span>: @foreach ($contaminants as $k)<a class="removal-link" href="{{ \App\Support\Contaminants::url($k) }}">{{ \App\Support\Contaminants::text($k)['h1'] }}</a>@if (! $loop->last) · @endif @endforeach</p>
@endif
@if ($filters->isNotEmpty())
<div class="wm-panel filter-pages" style="margin-top:0">
<h2 style="margin-top:0;font-size:20px" data-de="Passende Ersatzfilter und Teile" data-en="Matching replacement filters and parts">Passende Ersatzfilter und Teile</h2>
<ul class="filter-list">
@foreach ($filters->take(4) as $item)
@include('filters.card')
@endforeach
</ul>
@if ($filters->count() > 4)<p><a href="/ersatzfilter?q={{ urlencode($in['q']) }}" data-de="Alle {{ $filters->count() }} Treffer anzeigen" data-en="Show all {{ $filters->count() }} results">Alle {{ $filters->count() }} Treffer anzeigen</a></p>@endif
</div>
@endif
@if ($data['results']->isEmpty())
<div class="wm-panel" data-de="Keine Geräte gefunden. Entfernen Sie einen Filter." data-en="No devices found. Remove a filter.">Keine Geräte gefunden. Entfernen Sie einen Filter.</div>
@else
<div class="search-results product-grid">
@foreach ($data['results']->take(500) as $row)
@include('products.card', ['card' => $row['card'], 'tankless' => $row['facts']['tankless']])
@endforeach
</div>
@endif
</section>
</form>
</div>
</main>
@endsection

@push('scripts')
<script>
document.getElementById('searchForm').addEventListener('change',e=>{if(e.target.name!=='q')e.currentTarget.submit()});
</script>
@endpush
