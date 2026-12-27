@php
    use Illuminate\Support\Str;

    $isEn = app()->getLocale() === 'en';
    $answers = $question->publicAnswers;
    $name = $question->author ?: ($isEn ? 'Anonymous' : 'Anonym');
    $title = Str::limit($question->title, 60);
    $description = Str::limit(preg_replace('/\s+/', ' ', $answers->first()?->body ?? $question->body ?? $question->title), 155);
    $path = $question->path();
    $ld = $answers->isEmpty() ? [] : [['@context' => 'https://schema.org', '@type' => 'QAPage', 'mainEntity' => ['@type' => 'Question', 'name' => $question->title, 'text' => $question->body ?: $question->title,
        'answerCount' => $answers->count(), 'datePublished' => $question->created_at->toIso8601String(), 'author' => ['@type' => 'Person', 'name' => $name],
        'suggestedAnswer' => $answers->map(fn ($a) => ['@type' => 'Answer', 'text' => $a->body, 'datePublished' => $a->created_at->toIso8601String(), 'url' => config('wasser.site_url').($isEn ? '/en' : '').$path.'#antwort-'.$a->id,
            'author' => ['@type' => $a->editorial ? 'Organization' : 'Person', 'name' => $a->authorName()]])->all()]]];
@endphp
@extends('layouts.site', ['locale' => app()->getLocale(), 'title' => $title, 'description' => $description])

@push('head')
{{-- only in the language it was written in, and not before there is an answer --}}
@include('community.head', ['crumbs' => [['Community', '/community'], [$question->title, $path]], 'indexable' => $answers->isNotEmpty() && $question->locale === app()->getLocale()])
@endpush

@section('main')
<main>
<div class="container community-page community-question-page">
<div class="breadcrumbs"><a href="/">{{ $isEn ? 'Home' : 'Startseite' }}</a> / <a href="/community">Community</a> / <a href="/community#fragen">{{ $isEn ? 'Questions' : 'Fragen' }}</a></div>
<article class="wm-panel">
<h1 lang="{{ $question->locale }}">{{ $question->title }}</h1>
@if ($question->body)
<p lang="{{ $question->locale }}">{!! nl2br(e($question->body)) !!}</p>
@endif
<p class="meta">{{ $name }} · {{ $question->created_at->format($isEn ? 'j M Y' : 'd.m.Y') }}@if ($question->product?->status === \App\Models\Product::STATUS_PUBLISHED) · <a class="link" href="/products/{{ $question->product->slug }}">{{ $question->product->fullName() }}</a>@endif</p>
</article>
<section id="antworten">
<h2>{{ $answers->count() }} {{ $isEn ? ($answers->count() === 1 ? 'answer' : 'answers') : ($answers->count() === 1 ? 'Antwort' : 'Antworten') }}</h2>
@foreach ($answers as $a)
<article class="wm-panel community-answer" id="antwort-{{ $a->id }}">
<p>{!! nl2br(e($a->body)) !!}</p>
<p class="meta"><b>{{ $a->authorName() }}</b> · {{ $a->created_at->format($isEn ? 'j M Y' : 'd.m.Y') }}</p>
</article>
@endforeach
<div class="wm-panel">
<h3>{{ $isEn ? 'Your answer' : 'Ihre Antwort' }}</h3>
@if (session('answer_ok'))
<div class="form-success" role="status">{{ $isEn ? 'Thank you! We will check your answer and then publish it here.' : 'Danke! Wir prüfen Ihre Antwort und veröffentlichen sie dann hier.' }}</div>
@endif
@if ($errors->answer->any())
<div class="form-error" role="alert">@foreach ($errors->answer->all() as $e)<div>{{ $e }}</div>@endforeach</div>
@endif
<form method="post" action="{{ $path }}/antwort" class="installer-form community-form">
@csrf
<input type="text" name="website" class="hp" tabindex="-1" autocomplete="off" aria-hidden="true">
<label class="wide"><span>{{ $isEn ? 'Answer' : 'Antwort' }}</span><textarea name="body" rows="4" required minlength="10" maxlength="2000">{{ old('body') }}</textarea></label>
<label><span>{{ $isEn ? 'Name (optional)' : 'Name (optional)' }}</span><input name="name" maxlength="60" value="{{ old('name') }}" autocomplete="nickname"></label>
<p class="wide meta">{{ $isEn ? 'Your answer and the name you give will be public.' : 'Ihre Antwort und der angegebene Name werden öffentlich.' }} <a class="link" href="/datenschutz">{{ $isEn ? 'Privacy' : 'Datenschutz' }}</a></p>
<button class="btn primary" type="submit">{{ $isEn ? 'Send answer' : 'Antwort senden' }}</button>
</form>
</div>
</section>
@if ($others->isNotEmpty())
<section class="section"><h2>{{ $isEn ? 'More questions' : 'Weitere Fragen' }}</h2>
@foreach ($others as $q)
<a class="community-question" href="{{ $q->path() }}"><b lang="{{ $q->locale }}">{{ $q->title }}</b></a>
@endforeach
</section>
@endif
</div>
</main>
@endsection
