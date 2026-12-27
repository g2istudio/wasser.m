@php
    use App\Support\Contaminants;

    $isEn = app()->getLocale() === 'en';
    $i = $isEn ? 1 : 0;
    $prefix = config('wasser.site_url').($isEn ? '/en' : '');
    $path = Contaminants::url($key);
    $checked = \Illuminate\Support\Carbon::parse(Contaminants::CHECKED);
    $date = fn ($d) => $isEn ? $d->format('j M Y') : $d->format('d.m.Y');
    $title = $text['title'].(mb_strlen($text['title']) <= 46 ? ' | WASSER.MARKET' : '');
    $org = ['@type' => 'Organization', '@id' => config('wasser.site_url').'/#organization', 'name' => 'WASSER.MARKET', 'url' => config('wasser.site_url').'/'];
    $ld = ['@context' => 'https://schema.org', '@type' => 'Article', 'headline' => $text['h1'], 'description' => $text['lead'], 'inLanguage' => $isEn ? 'en' : 'de', 'url' => $prefix.$path,
        'mainEntityOfPage' => $prefix.$path, 'datePublished' => '2026-12-27', 'dateModified' => Contaminants::CHECKED, 'author' => $org, 'publisher' => $org,
        'citation' => array_map(fn ($s) => Contaminants::SOURCES[$s][2], $item['sources'])];
    $states = [
        'named' => ['laut Hersteller reduziert', 'reduced according to the manufacturer'],
        'typical' => ['typisch für diese Technik', 'typical for this technology'],
        'wide' => [($item['devices']['wide'] ?? '') === 'pharma' ? 'Hersteller nennt Medikamentenrückstände' : 'Hersteller nennt Schwermetalle allgemein', ($item['devices']['wide'] ?? '') === 'pharma' ? 'manufacturer names drug residues' : 'manufacturer names heavy metals in general'],
        'tech' => ['passende Technik, keine Angabe zu diesem Stoff', 'suitable technology, no statement on this substance'],
    ];
    $link = isset($item['filter']) ? '/products?filters='.$item['filter'] : \App\Support\CategoryPages::url($item['link'] ?? 'umkehrosmoseanlagen');
@endphp
@extends('layouts.site', ['locale' => app()->getLocale(), 'title' => $title, 'description' => $text['lead']])

@push('head')
@include('filters.head', ['path' => $path, 'index' => true, 'description' => $text['lead'], 'crumbs' => [[$isEn ? 'Home' : 'Startseite', '/'], [$isEn ? 'Contaminants' : 'Schadstoffe', '/schadstoffe'], [$text['name'], $path]]])
<link rel="stylesheet" href="/assets/css/contaminants.css?v={{ config('wasser.asset_version') }}">
@endpush

@push('scripts')
<script defer src="/assets/contaminants.js?v={{ config('wasser.asset_version') }}"></script>
@endpush

@section('main')
<main>
<div class="container cont-page">
<div class="breadcrumbs"><a href="/">{{ $isEn ? 'Home' : 'Startseite' }}</a> / <a href="/schadstoffe">{{ $isEn ? 'Contaminants' : 'Schadstoffe' }}</a> / {{ $text['name'] }}</div>
<div class="page-head cont-head cont-{{ $item['group'] }}">
<i aria-hidden="true">{{ $item['symbol'] }}</i>
<div><h1>{{ $text['h1'] }}</h1>
<p class="lead">{{ $text['lead'] }}</p></div>
</div>
<div class="cont-layout">
<div class="cont-main">
<section class="wm-panel" id="grenzwert">
<h2>{{ $isEn ? 'Which value applies?' : 'Welcher Wert gilt?' }}</h2>
@if ($limits)
<div class="cont-limits">
@foreach ($limits as $l)
<div @class(['is-main' => $loop->first, 'is-next' => $l['from']])><b>{{ $l['value'] }}</b><span>{{ $l['label'] }}</span>
@if ($l['note'])<span>{{ $l['note'] }}</span>@endif
@if ($l['from'])<span class="cont-date">{{ $isEn ? 'from' : 'ab' }} {{ $date($l['from']) }}</span>@elseif ($l['until'])<span class="cont-date">{{ $isEn ? 'until' : 'bis' }} {{ $date($l['until']->copy()->subDay()) }}</span>@endif
@if ($l['exact'])<small>= {{ $l['exact'] }}</small>@endif
</div>
@endforeach
</div>
@else
<p>{{ $isEn ? 'The German drinking water ordinance has no limit of its own for this.' : 'Einen eigenen Grenzwert enthält die Trinkwasserverordnung dafür nicht.' }}</p>
@endif
</section>
@include('contaminants.check', ['only' => $key])
<section class="wm-panel cont-text">
<h2>{{ $isEn ? 'Where does it come from?' : 'Woher kommt es?' }}</h2>
<p>{{ $text['source'] }}</p>
<h2>{{ $isEn ? 'What does it mean for health?' : 'Was bedeutet es für die Gesundheit?' }}</h2>
<p>{{ $text['health'] }}</p>
<h2 id="filter">{{ $isEn ? 'What helps against it?' : 'Was hilft dagegen?' }}</h2>
<ul class="cont-methods">
@foreach (Contaminants::methods($key) as $m => $level)
<li class="cont-level-{{ $level }}">@if ($article = Contaminants::METHODS[$m][2])<a href="/articles/{{ $article }}">{{ Contaminants::METHODS[$m][$i] }}</a>@else<b>{{ Contaminants::METHODS[$m][$i] }}</b>@endif<span><i class="cont-dot cont-dot-{{ $level }}" aria-hidden="true"></i>{{ Contaminants::LEVELS[$level][$i] }}</span></li>
@endforeach
</ul>
<p>{{ $text['filter'] }}</p>
<h2>{{ $isEn ? 'What you can do' : 'Was Sie tun können' }}</h2>
<p>{{ $text['act'] }}</p>
</section>
</div>
<aside class="cont-side">
<div class="wm-panel">
<h2>{{ $isEn ? 'At a glance' : 'Kurz gefasst' }}</h2>
<dl>
<dt>{{ $isEn ? 'Main value' : 'Wichtigster Wert' }}</dt><dd>{{ Contaminants::shortLimit($key) }}</dd>
@php($best = array_keys(Contaminants::methods($key), 's', true))
<dt>{{ $isEn ? 'Works well' : 'Wirkt gut' }}</dt><dd>{{ $best ? implode(', ', array_map(fn ($m) => Contaminants::METHODS[$m][$i], $best)) : ($isEn ? 'no household filter' : 'kein Haushaltsfilter') }}</dd>
@if ($found['total'])
<dt>{{ $isEn ? 'Devices' : 'Geräte' }}</dt><dd><a href="#geraete">{{ $isEn ? "{$found['total']} in the catalogue" : "{$found['total']} im Katalog" }}</a></dd>
@endif
</dl>
</div>
<div class="wm-panel">
<h2>{{ $isEn ? 'Related' : 'Verwandte Themen' }}</h2>
<ul>
@if (isset($item['article']))
<li><a href="/articles/{{ $item['article'] }}">{{ $isEn ? 'In-depth guide: ' : 'Ausführlicher Ratgeber: ' }}{{ $text['name'] }}</a></li>
@endif
@foreach ($item['related'] as $other)
<li><a href="{{ Contaminants::url($other) }}">{{ Contaminants::text($other)['name'] }}</a></li>
@endforeach
<li><a href="/schadstoffe">{{ $isEn ? 'All substances A to Z' : 'Alle Stoffe von A bis Z' }}</a></li>
</ul>
</div>
</aside>
</div>
@if ($found['total'])
<section class="section" id="geraete">
<h2>{{ $isEn ? 'Devices against '.(in_array($key, ['pfas'], true) ? $text['name'] : lcfirst($text['name'])) : 'Geräte gegen '.$text['name'] }}</h2>
<p>@if ($found['stated'])
@php($named = \App\Support\Removal::SUBSTANCES[$item['devices']['key']][$i])
{{ $isEn ? "For {$found['stated']} of {$found['total']} suitable devices the manufacturer states that they reduce this: {$named}. They come first." : "Bei {$found['stated']} von {$found['total']} passenden Geräten gibt der Hersteller eine Wirkung an gegen: {$named}. Sie stehen zuerst." }}
@else
{{ $isEn ? "{$found['total']} devices use a suitable technology. We have no manufacturer information on this substance itself yet, so ask for a test report before buying." : "{$found['total']} Geräte arbeiten mit einer passenden Technik. Zu diesem Stoff selbst liegen uns noch keine Herstellerangaben vor, fragen Sie vor dem Kauf deshalb nach einem Prüfbericht." }}
@endif</p>
<div class="product-grid">
@foreach ($found['devices'] as $d)
@if ($p = $products[$d['id']] ?? null)
<div class="cont-device"><p class="cont-state cont-state-{{ $d['state'] }}">{{ $d['state'] === 'rate' ? ($isEn ? 'Manufacturer: ' : 'Hersteller: ').($isEn ? str_replace(['bis zu', 'ca.'], ['up to', 'approx.'], preg_replace('/(?<=\d),(?=\d)/', '.', $d['rate'])) : $d['rate']) : $states[$d['state']][$i] }}</p>
@include('products.card', ['card' => $p->compareCard()])</div>
@endif
@endforeach
</div>
<p><a class="btn primary" href="{{ $link }}">{{ $isEn ? 'More suitable devices' : 'Weitere passende Geräte' }}</a> <a class="btn" href="/finder">{{ $isEn ? 'Find a system' : 'Anlage finden' }}</a></p>
<p class="meta">{{ $isEn ? 'This is not a test ranking. Percentages are manufacturer information.' : 'Das ist keine Testrangliste. Prozentwerte sind Angaben der Hersteller.' }}</p>
</section>
@endif
<section class="wm-panel cont-text">
<h2>{{ $isEn ? 'Frequently asked questions' : 'Häufige Fragen' }}</h2>
@foreach ($text['faq'] as [$q, $a])
<h3>{{ $q }}</h3>
<p>{{ $a }}</p>
@endforeach
</section>
<section class="cont-sources">
<h2>{{ $isEn ? 'Sources' : 'Quellen' }}</h2>
<ul>
@foreach ($item['sources'] as $s)
<li><a href="{{ Contaminants::SOURCES[$s][2] }}" rel="noopener" target="_blank">{{ Contaminants::SOURCES[$s][$i] }}</a></li>
@endforeach
</ul>
<p class="meta">{{ $isEn ? 'Values checked on '.$date($checked).'. This page gives general information and does not replace medical advice or a laboratory test.' : 'Werte geprüft am '.$date($checked).'. Diese Seite informiert allgemein und ersetzt weder ärztlichen Rat noch eine Laboranalyse.' }}</p>
</section>
</div>
</main>
@endsection
