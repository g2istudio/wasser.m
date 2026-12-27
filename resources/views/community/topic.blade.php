@php
    use App\Support\CommunityTopics;

    $isEn = app()->getLocale() === 'en';
    $text = CommunityTopics::text($topic);
    ['count' => $count, 'critical' => $critical] = $topicCounts[$topic];
    $title = strtr($text['title'], [':n' => $count]);
    $description = strtr($text['description'], [':n' => $count]);
    $ld = [['@context' => 'https://schema.org', '@type' => 'CollectionPage', 'inLanguage' => $isEn ? 'en' : 'de', 'name' => $text['h1'], 'url' => config('wasser.site_url').($isEn ? '/en' : '').$path, 'description' => $description]];
@endphp
@extends('layouts.site', ['locale' => app()->getLocale(), 'title' => $title, 'description' => $description])

@push('head')
@include('community.head', ['crumbs' => [['Community', '/community'], [$text['name'], $path]]])
@endpush

@section('main')
<main>
<div class="container community-page">
<div class="breadcrumbs"><a href="/">{{ $isEn ? 'Home' : 'Startseite' }}</a> / <a href="/community">Community</a> / {{ $text['name'] }}</div>
<div class="page-head">
<h1>{{ $text['h1'] }}</h1>
@foreach ($text['intro'] as $p)
<p class="lead">{{ $p }}</p>
@endforeach
</div>
<div class="category-facts">
<div><b>{{ $count }}</b><span>{{ $isEn ? 'experiences mention this topic' : 'Erfahrungen nennen dieses Thema' }}</span></div>
<div><b>{{ $critical }}</b><span>{{ $isEn ? 'of them with 1 to 3 stars' : 'davon mit 1 bis 3 Sternen' }}</span></div>
</div>
<section class="wm-panel category-text">
<h2>{{ $isEn ? 'What to look for' : 'Worauf Sie achten sollten' }}</h2>
<ul>
@foreach ($text['checks'] as $check)
<li>{{ $check }}</li>
@endforeach
</ul>
<p class="community-jump">@foreach (CommunityTopics::all()[$topic]['links'] as [$url, $de, $en])<a class="btn" href="{{ $url }}">{{ $isEn ? $en : $de }}</a>@endforeach<a class="btn" href="/community#frage-stellen">{{ $isEn ? 'Ask a question' : 'Frage stellen' }}</a></p>
</section>
@include('community.explorer')
<section class="section" aria-labelledby="topics-title">
<h2 id="topics-title">{{ $isEn ? 'More topics' : 'Weitere Themen' }}</h2>
@include('community.topics')
</section>
@includeWhen($hasExternal, 'community.origin')
</div>
</main>
@endsection

@push('scripts')
<script defer src="/assets/community.js?v={{ config('wasser.asset_version') }}"></script>
@endpush
