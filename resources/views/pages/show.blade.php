@extends('layouts.site', [
    'locale' => $page->locale,
    'title' => $page->title,
    'description' => $page->description,
    'stylesheets' => $page->stylesheets ?: null,
    'headHtml' => $page->head_html,
    'bodyAttrs' => $page->body_attrs ?: 'class="wm-v2"',
    'topbarTagline' => $page->topbar_tagline,
    'mainHtml' => $page->main_html,
    'tailHtml' => $page->tail_html,
])
