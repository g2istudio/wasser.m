@extends('layouts.site', [
    'locale' => $page->locale,
    'title' => $page->title,
    'description' => $page->description ?: ($page->pageable instanceof \App\Models\Brand ? $page->pageable->name.': Wasserfilter und Anlagen mit technischen Daten, Preisen und Vergleichen auf WASSER.MARKET.' : null),
    'stylesheets' => $page->stylesheets ?: null,
    'headHtml' => $page->head_html,
    'bodyAttrs' => $page->body_attrs ?: 'class="wm-v2"',
    'topbarTagline' => $page->topbar_tagline,
    'mainHtml' => $page->main_html,
    'tailHtml' => $page->tail_html,
])


@push('head')
@if ($page->pageable instanceof \App\Models\Product)
<meta name="wm-description-en" content="{{ \App\Support\EnglishText::product($page->pageable) }}">
@elseif ($page->pageable instanceof \App\Models\Brand)
<meta name="wm-description-en" content="{{ \App\Support\EnglishText::brand($page->pageable) }}">
@endif
@endpush
