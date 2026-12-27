@php
    use App\Support\CommunityTopics;

    $isEn = app()->getLocale() === 'en';
    $prefix = config('wasser.site_url').($isEn ? '/en' : '');
    $title = $total
        ? ($isEn ? "Water filter reviews: $total user experiences" : "Wasserfilter Erfahrungen: $total Bewertungen von Nutzern")
        : ($isEn ? 'Experiences with water filters' : 'Erfahrungen mit Wasserfiltern');
    $description = $isEn ? 'Search user experiences with water filters and reverse osmosis systems by device and topic: noise, taste, installation, costs. Ask questions and rate your device.'
        : 'Erfahrungen mit Wasserfiltern und Osmoseanlagen nach Gerät und Thema durchsuchen: Lautstärke, Geschmack, Einbau, Kosten. Fragen stellen und Gerät bewerten.';
    $ld = [['@context' => 'https://schema.org', '@type' => 'CollectionPage', 'inLanguage' => $isEn ? 'en' : 'de', 'name' => $title, 'url' => $prefix.'/community', 'description' => $description,
        'mainEntity' => ['@type' => 'ItemList', 'itemListElement' => collect($topicCounts)->keys()->map(fn ($k, $i) => [
            '@type' => 'ListItem', 'position' => $i + 1, 'url' => $prefix.'/community/'.$k, 'name' => CommunityTopics::text($k)['name']])->all()]]];
@endphp
@extends('layouts.site', ['locale' => app()->getLocale(), 'title' => $title, 'description' => $description])

@push('head')
@include('community.head', ['crumbs' => [['Community', '/community']]])
@endpush

@section('main')
<main>
<div class="container community-page">
<div class="breadcrumbs"><a href="/">{{ $isEn ? 'Home' : 'Startseite' }}</a> / Community</div>
<section class="community-top">
<div>
<h1>{{ $isEn ? 'Experiences with water filters' : 'Erfahrungen mit Wasserfiltern' }}</h1>
<p class="lead">@if ($total){{ $isEn ? "$total experiences with $devices devices, sorted by topic. Read what works in everyday use, ask a question or rate your own device." : "$total Erfahrungen zu $devices Geräten, nach Themen geordnet. Lesen Sie, was sich im Alltag bewährt, stellen Sie eine Frage oder bewerten Sie Ihr eigenes Gerät." }}@else{{ $isEn ? 'Read what works in everyday use, ask a question or rate your own device.' : 'Lesen Sie, was sich im Alltag bewährt, stellen Sie eine Frage oder bewerten Sie Ihr eigenes Gerät.' }}@endif</p>
<nav class="community-jump" aria-label="{{ $isEn ? 'On this page' : 'Auf dieser Seite' }}"><a class="btn" href="#erfahrungen">{{ $isEn ? 'Read experiences' : 'Erfahrungen lesen' }}</a><a class="btn" href="#fragen">{{ $isEn ? 'Questions and answers' : 'Fragen und Antworten' }}</a></nav>
</div>
<div class="community-rate" id="bewerten">
<h2>{{ $isEn ? 'Rate your device' : 'Ihr Gerät bewerten' }}</h2>
<form action="/suche" method="get" data-device-picker="rate">
<label for="rate-device">{{ $isEn ? 'Which device do you use?' : 'Welches Gerät nutzen Sie?' }}</label>
<div class="autocomplete-wrap"><input id="rate-device" type="search" name="q" autocomplete="off" placeholder="{{ $isEn ? 'Brand or model' : 'Marke oder Modell' }}"><div class="autocomplete-results" role="listbox"></div></div>
<button class="btn primary" type="submit">{{ $isEn ? 'Find device' : 'Gerät finden' }}</button>
</form>
<p class="meta" data-rate-status role="status">{{ $isEn ? 'Good or bad: every honest review helps. We check it before it appears.' : 'Ob gut oder schlecht: jede ehrliche Bewertung hilft. Wir prüfen sie, bevor sie erscheint.' }}</p>
</div>
</section>
@if ($topicCounts)
<section class="section" aria-labelledby="topics-title">
<h2 id="topics-title">{{ $isEn ? 'What would you like to know?' : 'Was möchten Sie wissen?' }}</h2>
@include('community.topics')
</section>
@endif
@include('community.explorer')
<section class="section" id="fragen" aria-labelledby="questions-title">
<h2 id="questions-title">{{ $isEn ? 'Questions and answers' : 'Fragen und Antworten' }}</h2>
<div class="community-qa">
<div>
@forelse ($questions as $q)
<a class="community-question" href="{{ $q->path() }}"><b lang="{{ $q->locale }}">{{ $q->title }}</b><small>@if ($q->product){{ $q->product->fullName() }} · @endif{{ $q->public_answers_count }} {{ $isEn ? ($q->public_answers_count === 1 ? 'answer' : 'answers') : ($q->public_answers_count === 1 ? 'Antwort' : 'Antworten') }}</small></a>
@empty
<div class="community-empty"><p><b>{{ $isEn ? 'No question has been published yet.' : 'Noch ist keine Frage veröffentlicht.' }}</b></p><p>{{ $isEn ? 'Ask what you could not find in the data sheets: about your water, the installation or a certain device.' : 'Fragen Sie, was Sie in keinem Datenblatt finden: zu Ihrem Wasser, zum Einbau oder zu einem bestimmten Gerät.' }}</p></div>
@endforelse
</div>
<div class="wm-panel" id="frage-stellen">
<h3>{{ $isEn ? 'Ask a question' : 'Frage stellen' }}</h3>
@if (session('question_ok'))
<div class="form-success" role="status">{{ $isEn ? 'Thank you! We will check your question and then publish it here.' : 'Danke! Wir prüfen Ihre Frage und veröffentlichen sie dann hier.' }}</div>
@endif
@if ($errors->question->any())
<div class="form-error" role="alert">@foreach ($errors->question->all() as $e)<div>{{ $e }}</div>@endforeach</div>
@endif
<form method="post" action="/community/fragen" class="installer-form community-form">
@csrf
<input type="text" name="website" class="hp" tabindex="-1" autocomplete="off" aria-hidden="true">
<label class="wide"><span>{{ $isEn ? 'Your question' : 'Ihre Frage' }}</span><input name="title" required minlength="10" maxlength="160" value="{{ old('title') }}" placeholder="{{ $isEn ? 'e.g. Which filter suits very hard water?' : 'z. B. Welcher Filter passt zu sehr hartem Wasser?' }}"></label>
<label class="wide"><span>{{ $isEn ? 'Details (optional)' : 'Einzelheiten (optional)' }}</span><textarea name="body" rows="3" maxlength="1500">{{ old('body') }}</textarea></label>
<div class="community-field" data-device-picker="pick"><label for="ask-device">{{ $isEn ? 'Device (optional)' : 'Gerät (optional)' }}</label><div class="autocomplete-wrap"><input id="ask-device" type="search" autocomplete="off" placeholder="{{ $isEn ? 'Brand or model' : 'Marke oder Modell' }}"><div class="autocomplete-results" role="listbox"></div></div><input type="hidden" name="product"></div>
<label><span>{{ $isEn ? 'Name (optional)' : 'Name (optional)' }}</span><input name="name" maxlength="60" value="{{ old('name') }}" autocomplete="nickname"></label>
<p class="wide meta">{{ $isEn ? 'Your question and the name you give will be public. Please no phone numbers or addresses.' : 'Ihre Frage und der angegebene Name werden öffentlich. Bitte keine Telefonnummern oder Adressen.' }} <a class="link" href="/datenschutz">{{ $isEn ? 'Privacy' : 'Datenschutz' }}</a></p>
<button class="btn primary" type="submit">{{ $isEn ? 'Send question' : 'Frage senden' }}</button>
</form>
</div>
</div>
</section>
<section class="section" id="professionals"><div class="wm-panel community-help">
<div><h2>{{ $isEn ? 'Help with installation' : 'Hilfe bei der Installation' }}</h2>
<p>{{ $isEn ? 'Describe what you want to install and where. Businesses can also register here.' : 'Beschreiben Sie, was Sie wo einbauen möchten. Fachbetriebe können sich hier auch eintragen.' }}</p></div>
<a class="btn" href="/professionals">{{ $isEn ? 'Find installers' : 'Fachbetriebe finden' }}</a>
</div></section>
<section class="section"><h2>{{ $isEn ? 'Good to know before you buy' : 'Vor dem Kauf gut zu wissen' }}</h2>
@include('partials.guides')
</section>
@includeWhen($hasExternal, 'community.origin')
</div>
</main>
@endsection

@push('scripts')
<script defer src="/assets/community.js?v={{ config('wasser.asset_version') }}"></script>
@endpush
