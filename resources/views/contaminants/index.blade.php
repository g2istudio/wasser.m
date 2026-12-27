@php
    use App\Support\Contaminants;
    use Illuminate\Support\Str;

    $isEn = app()->getLocale() === 'en';
    $prefix = config('wasser.site_url').($isEn ? '/en' : '');
    $all = collect(Contaminants::all())->map(fn ($c, $k) => $c + ['text' => Contaminants::text($k)])
        ->sortBy(fn ($c) => Str::ascii($c['text']['name']), SORT_FLAG_CASE | SORT_STRING);
    $title = $isEn ? 'Contaminants in drinking water: '.$all->count().' substances A to Z' : 'Schadstoffe im Trinkwasser: '.$all->count().' Stoffe von A bis Z';
    $description = $isEn ? 'Limits, sources and suitable filters for '.$all->count().' substances in drinking water, from arsenic to viruses. Check your value and see which filter removes what.'
        : 'Grenzwerte, Herkunft und passende Filter für '.$all->count().' Stoffe im Trinkwasser, von Arsen bis Viren. Messwert prüfen und sehen, welcher Filter was entfernt.';
    $ld = ['@context' => 'https://schema.org', '@type' => 'CollectionPage', 'inLanguage' => $isEn ? 'en' : 'de', 'name' => $title, 'url' => $prefix.'/schadstoffe', 'description' => $description,
        'mainEntity' => ['@type' => 'ItemList', 'numberOfItems' => $all->count(), 'itemListElement' => $all->keys()->map(fn ($k, $i) => [
            '@type' => 'ListItem', 'position' => $i + 1, 'url' => $prefix.Contaminants::url($k), 'name' => $all[$k]['text']['name']])->all()]];
@endphp
@extends('layouts.site', ['locale' => app()->getLocale(), 'title' => $title, 'description' => $description])

@push('head')
@include('filters.head', ['path' => '/schadstoffe', 'index' => true, 'crumbs' => [[$isEn ? 'Home' : 'Startseite', '/'], [$isEn ? 'Contaminants' : 'Schadstoffe', '/schadstoffe']]])
<link rel="stylesheet" href="/assets/css/contaminants.css?v={{ config('wasser.asset_version') }}">
@endpush

@push('scripts')
<script defer src="/assets/contaminants.js?v={{ config('wasser.asset_version') }}"></script>
@endpush

@section('main')
<main>
<div class="container cont-page">
<div class="breadcrumbs"><a href="/">{{ $isEn ? 'Home' : 'Startseite' }}</a> / {{ $isEn ? 'Contaminants' : 'Schadstoffe' }}</div>
<div class="page-head">
<h1>{{ $isEn ? 'Contaminants in drinking water' : 'Schadstoffe im Trinkwasser' }}</h1>
<p class="lead">{{ $isEn ? 'What can be in your water, which limit applies, where it comes from and which filter really helps.' : 'Was im Wasser sein kann, welcher Grenzwert gilt, woher es kommt und welcher Filter wirklich hilft.' }}</p>
</div>
<div class="cont-tools" data-cont-list>
<input type="search" data-search aria-label="{{ $isEn ? 'Search for a substance' : 'Stoff suchen' }}" placeholder="{{ $isEn ? 'Search: lead, nitrate, glyphosate …' : 'Suchen: Blei, Nitrat, Glyphosat …' }}">
<div class="cont-chips" role="group" aria-label="{{ $isEn ? 'Groups' : 'Gruppen' }}">
<button type="button" data-group="" aria-pressed="true">{{ $isEn ? 'All' : 'Alle' }}</button>
@foreach (Contaminants::GROUPS as $group => [$de, $en])
<button type="button" data-group="{{ $group }}" aria-pressed="false">{{ $isEn ? $en : $de }}</button>
@endforeach
</div>
</div>
<div class="cont-grid">
@foreach ($all as $k => $c)
<a class="cont-card cont-{{ $c['group'] }}" href="{{ Contaminants::url($k) }}" data-group="{{ $c['group'] }}" data-words="{{ mb_strtolower($c['de']['name'].' '.$c['en']['name'].' '.$c['symbol'].' '.($c['aliases'] ?? '')) }}">
<i aria-hidden="true">{{ $c['symbol'] }}</i>
<span><b>{{ $c['text']['name'] }}</b><small>{{ $c['text']['short'] }}</small>
<em>{{ Contaminants::shortLimit($k) }}</em></span></a>
@endforeach
</div>
<p class="cont-empty" data-empty hidden>{{ $isEn ? 'No substance found. Try another name.' : 'Kein Stoff gefunden. Versuchen Sie einen anderen Namen.' }}</p>
@include('contaminants.check')
<section class="section">
<h2>{{ $isEn ? 'Which filter removes what?' : 'Welcher Filter entfernt was?' }}</h2>
<p class="cont-legend">@foreach (Contaminants::LEVELS as $l => [$de, $en])<span><i class="cont-dot cont-dot-{{ $l }}"></i>{{ $isEn ? $en : $de }}</span>@endforeach</p>
<div class="category-table-wrap"><table class="spec-table cont-matrix">
<thead><tr><th>{{ $isEn ? 'Substance' : 'Stoff' }}</th>@foreach (Contaminants::METHODS as [$de, $en])<th>{{ $isEn ? $en : $de }}</th>@endforeach</tr></thead>
<tbody>
@foreach ($all as $k => $c)
<tr><td><a href="{{ Contaminants::url($k) }}">{{ $c['text']['name'] }}</a></td>@foreach (Contaminants::methods($k) as $level)<td><i class="cont-dot cont-dot-{{ $level }}" role="img" aria-label="{{ Contaminants::LEVELS[$level][$isEn ? 1 : 0] }}"></i></td>@endforeach</tr>
@endforeach
</tbody></table></div>
<p class="meta">{{ $isEn ? 'The table describes the technology in general. What a certain device achieves is only shown by a test report for this model.' : 'Die Tabelle beschreibt die Technik allgemein. Was ein bestimmtes Gerät leistet, belegt nur ein Prüfbericht für dieses Modell.' }}</p>
</section>
<section class="wm-panel category-text">
<h2>{{ $isEn ? 'Measure first, then filter' : 'Erst messen, dann filtern' }}</h2>
<p>{{ $isEn ? 'Public drinking water in Germany is closely monitored and usually meets all limits. A filter mainly makes sense for substances from your own pipes, for hard water, for taste or as a precaution.' : 'Öffentliches Trinkwasser wird in Deutschland streng überwacht und hält die Grenzwerte in aller Regel ein. Ein Filter ist vor allem sinnvoll bei Stoffen aus den eigenen Leitungen, bei hartem Wasser, für den Geschmack oder zur Vorsorge.' }}</p>
<p>{{ $isEn ? 'You find the values for your area in the annual analysis of your water supplier. Substances from pipes in the building are not included, only a test at your own tap shows them. Private wells should be tested regularly.' : 'Die Werte für Ihren Ort stehen in der jährlichen Analyse Ihres Wasserversorgers. Stoffe aus den Leitungen im Haus sind darin nicht enthalten, sie zeigt nur eine Probe an Ihrem Hahn. Hausbrunnen sollten regelmäßig untersucht werden.' }}</p>
<p><a class="btn primary" href="/finder">{{ $isEn ? 'Find a suitable system' : 'Passende Anlage finden' }}</a> <a class="btn" href="/wasserqualitaet">{{ $isEn ? 'Check water hardness' : 'Wasserhärte prüfen' }}</a></p>
</section>
</div>
</main>
@endsection
