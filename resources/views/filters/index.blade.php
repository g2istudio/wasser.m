@php
    use App\Support\FilterCatalog;
    $isEn = app()->getLocale() === 'en';
    $num = fn ($n) => number_format($n, 0, ',', $isEn ? ',' : '.');
    $filterCount = $items->where('kind', 'filter')->count();
    $partCount = $items->count() - $filterCount;
    $title = $isEn ? 'Find replacement water filters by device or number' : 'Ersatzfilter finden: nach Gerät oder Artikelnummer';
    $description = $isEn
        ? "{$num($filterCount)} replacement filters and {$num($partCount)} spare parts for {$num($deviceCount)} water filter devices: matching models, change intervals, prices and shops."
        : "{$num($filterCount)} Ersatzfilter und {$num($partCount)} Ersatzteile für {$num($deviceCount)} Wasserfilter-Geräte: passende Modelle, Wechselintervalle, Preise und Anbieter.";
    $faq = $isEn ? [
        ['How do I find out which filter fits my device?', 'Choose the brand and the model above, or search for the number on the old cartridge. The list shows the filters that the manufacturer or a shop names for this model.'],
        ['How often does a water filter have to be changed?', 'It depends on the filter type, the water and the amount used. We show the interval stated by the manufacturer. If a range is given, change earlier with hard water or high use.'],
        ['Can I use a filter from another brand?', 'Only if size, connection and filter rating match. A wrong cartridge can leak or let unfiltered water past, and the warranty may be affected. If in doubt, take the article number of the manufacturer.'],
        ['Does WASSER.MARKET sell filters?', 'No. We collect data and link to the shop where we found the price. The price can change there.'],
    ] : [
        ['Wie finde ich heraus, welcher Filter in mein Gerät passt?', 'Wählen Sie oben Marke und Modell oder suchen Sie nach der Nummer auf der alten Kartusche. Die Liste zeigt die Filter, die der Hersteller oder ein Händler für dieses Modell nennt.'],
        ['Wie oft muss ein Wasserfilter gewechselt werden?', 'Das hängt von Filterart, Wasser und Verbrauch ab. Wir zeigen das Intervall des Herstellers. Nennt er eine Spanne, wechseln Sie bei hartem Wasser oder hohem Verbrauch früher.'],
        ['Kann ich einen Filter einer anderen Marke verwenden?', 'Nur wenn Größe, Anschluss und Filterfeinheit übereinstimmen. Eine falsche Kartusche kann undicht sein oder ungefiltertes Wasser vorbeilassen, und die Garantie kann betroffen sein. Im Zweifel nehmen Sie die Artikelnummer des Herstellers.'],
        ['Verkauft WASSER.MARKET Filter?', 'Nein. Wir sammeln Daten und verlinken den Anbieter, bei dem wir den Preis gefunden haben. Dort kann sich der Preis ändern.'],
    ];
    $crumbs = [[$isEn ? 'Home' : 'Startseite', '/'], [$isEn ? 'Replacement filters' : 'Ersatzfilter', '/ersatzfilter']];
    $ld = ['@context' => 'https://schema.org', '@type' => 'CollectionPage', 'inLanguage' => $isEn ? 'en' : 'de', 'name' => $title, 'description' => $description,
        'url' => config('wasser.site_url').($isEn ? '/en' : '').'/ersatzfilter'];
    $more = $found ? $found['items']->count() - 60 : 0;
@endphp
@extends('layouts.site', ['locale' => app()->getLocale(), 'title' => $title, 'description' => $description])

@push('head')
@include('filters.head', ['path' => '/ersatzfilter', 'index' => ! $device && $q === ''])
@endpush

@section('main')
<main>
<div class="container filter-pages">
<div class="breadcrumbs"><a href="/">{{ $isEn ? 'Home' : 'Startseite' }}</a> / {{ $isEn ? 'Replacement filters' : 'Ersatzfilter' }}</div>
<div class="page-head">
<h1>{{ $isEn ? 'Find replacement filters and spare parts' : 'Ersatzfilter und Ersatzteile finden' }}</h1>
<p class="lead">{{ $isEn ? 'Choose your device and see which filters fit, how often they are changed and what they cost.' : 'Gerät wählen und sehen, welche Filter passen, wie oft sie gewechselt werden und was sie kosten.' }}</p>
</div>
@include('filters.finder', ['brandSlug' => $device?->brand?->slug, 'deviceSlug' => $device?->slug])

@if ($device)
@php($year = \App\Support\Tco::running($device))
<section class="wm-panel" id="ergebnis">
<div class="filter-device">
<img src="{{ $device->imageUrl() }}" alt="" width="96" height="96">
<div><h2>{{ $isEn ? 'Filters for' : 'Filter für' }} {{ $device->fullName() }}</h2>
@if ($year && $year['filters'] > 0.5)
<p>{{ $isEn ? 'Filters cost about' : 'Die Filter kosten rund' }} <b>{{ \App\Support\Tco::eur((float) $year['filters'], 0) }}</b> {{ $isEn ? 'per year when changed on schedule.' : 'pro Jahr, wenn sie nach Plan gewechselt werden.' }}</p>
@endif
<p><a href="/products/{{ $device->slug }}">{{ $isEn ? 'All data on this device' : 'Alle Daten zu diesem Gerät' }}</a></p></div>
</div>
@if ($device->replacementFilters->isNotEmpty())
<h3>{{ $isEn ? 'Matching filters' : 'Passende Filter' }}</h3>
<ul class="care-list">
@foreach ($device->replacementFilters->sortByDesc(fn ($f) => $f->isCounted()) as $f)
@include('products.care-item')
@endforeach
</ul>
@endif
@if ($device->spareParts->isNotEmpty())
<h3>{{ $isEn ? 'Spare parts and accessories' : 'Ersatzteile und Zubehör' }}</h3>
<ul class="care-list">
@foreach ($device->spareParts as $f)
@include('products.care-item')
@endforeach
</ul>
@endif
</section>
@endif

@if ($found)
<section class="wm-panel" id="ergebnis">
<h2>{{ $isEn ? 'Results for' : 'Ergebnisse für' }} {{ $isEn ? '“'.$q.'”' : '„'.$q.'“' }}</h2>
@if ($found['devices']->isNotEmpty())
<h3>{{ $isEn ? 'Devices' : 'Geräte' }}</h3>
<ul class="category-more">
@foreach ($found['devices']->take(12) as $d)
<li><a href="/ersatzfilter?geraet={{ $d['slug'] }}#ergebnis">{{ $d['full'] }}</a></li>
@endforeach
</ul>
@endif
@if ($found['items']->isNotEmpty())
<h3>{{ $isEn ? 'Filters and parts' : 'Filter und Teile' }} ({{ $found['items']->count() }})</h3>
<ul class="filter-list">
@foreach ($found['items']->take(60) as $item)
@include('filters.card')
@endforeach
</ul>
@if ($more > 0)<p class="wm-note">{{ $isEn ? "$more more results. Add the brand or the number to narrow the search." : "Weitere $more Treffer. Mit Marke oder Nummer wird die Suche genauer." }}</p>@endif
@elseif ($found['devices']->isEmpty())
<p>{{ $isEn ? 'We do not have this number or name yet. Check the spelling, or choose the brand and model above.' : 'Diese Nummer oder diesen Namen haben wir noch nicht. Prüfen Sie die Schreibweise oder wählen Sie oben Marke und Modell.' }}</p>
<p><a class="btn small" href="/suche?q={{ urlencode($q) }}">{{ $isEn ? 'Search all devices' : 'In allen Geräten suchen' }}</a></p>
@endif
</section>
@endif

<section class="section">
<h2>{{ $isEn ? 'By type' : 'Nach Art' }}</h2>
<ul class="filter-types">
@foreach ($types as $key => $n)
<li><a href="/ersatzfilter/typ/{{ $key }}"><b>{{ FilterCatalog::TYPES[$key][$isEn ? 2 : 1] }}</b><span>{{ $n }}</span></a></li>
@endforeach
</ul>
</section>
@if ($popular->isNotEmpty() && ! $device && ! $found)
<section class="section">
<h2>{{ $isEn ? 'Filters that fit many devices' : 'Filter, die in viele Geräte passen' }}</h2>
<ul class="filter-list">
@foreach ($popular as $item)
@include('filters.card')
@endforeach
</ul>
</section>
@endif
<section class="section">
<h2>{{ $isEn ? 'By brand' : 'Nach Marke' }}</h2>
<ul class="category-more">
@foreach ($brands as $b)
<li><a href="/ersatzfilter/marke/{{ $b['slug'] }}">{{ $b['name'] }}</a> ({{ $b['devices'] }})</li>
@endforeach
</ul>
<p class="wm-note">{{ $isEn ? 'In brackets: devices whose filters or parts we know.' : 'In Klammern: Geräte, deren Filter oder Teile wir kennen.' }}</p>
</section>
<section class="wm-panel category-text">
<h2>{{ $isEn ? 'Frequently asked questions' : 'Häufige Fragen' }}</h2>
@foreach ($faq as [$question, $answer])
<h3>{{ $question }}</h3>
<p>{{ $answer }}</p>
@endforeach
</section>
</div>
</main>
@endsection
