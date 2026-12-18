@extends('layouts.site', ['title' => $title.' | WASSER.MARKET', 'description' => $text])
@push('head')<meta name="robots" content="noindex">@endpush
@section('main')
<main><div class="container"><div class="wm-panel" style="max-width:640px;margin:40px auto">
<h1>{{ $title }}</h1><p>{{ $text }}</p><p><a class="btn primary" href="{{ $link }}">Weiter</a></p>
</div></div></main>
@endsection
