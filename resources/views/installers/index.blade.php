@php($site = config('wasser.site_url'))
@extends('layouts.site', [
    'title' => 'Fachbetriebe für Wasserfilter & Umkehrosmose finden | WASSER.MARKET',
    'description' => 'Fachbetriebe für Wasserfilter, Umkehrosmose, Enthärtung, Installation und Wartung nach PLZ und Spezialisierung finden und kostenlos Angebote anfragen.',
    'stylesheets' => ['/assets/css/core.css', '/assets/css/content.css'],
])

@push('head')
<link rel="canonical" href="{{ $site }}/professionals">
<meta name="robots" content="{{ $installers->where('sample', false)->isEmpty() ? 'noindex,follow' : 'index,follow' }}">
@endpush

@section('main')
<main>
<div class="container">
<div class="breadcrumbs"><a href="/">Startseite</a> / <a href="/community">Community</a> / <span data-de="Profis" data-en="Professionals">Profis</span></div>
<section class="professional-directory-hero">
<span class="professionals-kicker" data-de="Fachbetriebe in Deutschland" data-en="Installers in Germany">Fachbetriebe in Deutschland</span>
<h1 data-de="Profis für Wassertechnik finden" data-en="Find water treatment professionals">Profis für Wassertechnik finden</h1>
<p class="lead" data-de="Nach PLZ, Stadt oder Spezialisierung suchen, Leistungen und Richtpreise vergleichen und direkt ein Angebot anfragen." data-en="Search by postcode, city or specialty, compare services and guide prices and request a quote directly.">Nach PLZ, Stadt oder Spezialisierung suchen, Leistungen und Richtpreise vergleichen und direkt ein Angebot anfragen.</p>
<form class="professional-directory-filters" method="get" action="/professionals">
<label><span data-de="PLZ, Stadt oder Region" data-en="Postcode, city or region">PLZ, Stadt oder Region</span><input type="search" name="q" value="{{ $q }}" placeholder="z. B. 60311 oder Hamburg"></label>
<label><span data-de="Spezialisierung" data-en="Specialty">Spezialisierung</span><select name="s"><option value="" data-de="Alle Spezialisierungen" data-en="All specialties">Alle Spezialisierungen</option>@foreach ($specialties as $s)<option value="{{ $s }}" @selected($specialty === $s)>{{ $s }}</option>@endforeach</select></label>
<button class="btn primary" type="submit" data-de="Suchen" data-en="Search">Suchen</button>
</form>
<p class="professional-result-count" aria-live="polite"><b>{{ $installers->count() }}</b> <span data-de="Profile gefunden" data-en="profiles found">Profile gefunden</span>@if ($q !== '' || $specialty !== '') · <a href="/professionals" data-de="Filter zurücksetzen" data-en="Reset filters">Filter zurücksetzen</a>@endif</p>
</section>
<section class="section">
@if ($installers->isEmpty())
<div class="professional-empty" data-de="Für diese Suche gibt es noch keinen eingetragenen Betrieb. Senden Sie uns unten eine Anfrage, wir vermitteln Ihnen einen Fachbetrieb." data-en="No installer is listed for this search yet. Send us a request below and we will refer one.">Für diese Suche gibt es noch keinen eingetragenen Betrieb. Senden Sie uns unten eine Anfrage, wir vermitteln Ihnen einen Fachbetrieb.</div>
@else
<div class="professional-grid professional-directory-grid">
@foreach ($installers as $i)
@include('installers._card', ['i' => $i])
@endforeach
</div>
@endif
@if ($installers->contains('sample', true))
<p class="professionals-disclaimer" data-de="Einträge mit „Musterprofil“ sind Beispiele. Namen, Preise und Bewertungen sind nicht real; Anfragen an sie gehen an unser Team." data-en="Entries marked “sample profile” are examples. Names, prices and ratings are not real; requests to them go to our team.">Einträge mit „Musterprofil“ sind Beispiele. Namen, Preise und Bewertungen sind nicht real; Anfragen an sie gehen an unser Team.</p>
@endif
</section>
@include('installers._request-form', ['installer' => null])
<section class="wm-panel installer-cta">
<h2 data-de="Sie sind Fachbetrieb?" data-en="Are you an installer?">Sie sind Fachbetrieb?</h2>
<p data-de="Tragen Sie Ihren Betrieb kostenlos ein. Nach einer kurzen Prüfung erscheint Ihr Profil im Verzeichnis und Sie erhalten Anfragen aus Ihrer Region." data-en="List your business for free. After a short check your profile appears in the directory and you receive requests from your region.">Tragen Sie Ihren Betrieb kostenlos ein. Nach einer kurzen Prüfung erscheint Ihr Profil im Verzeichnis und Sie erhalten Anfragen aus Ihrer Region.</p>
<a class="btn" href="/professionals/eintragen" data-de="Betrieb eintragen" data-en="List your business">Betrieb eintragen</a>
</section>
</div>
</main>
@endsection
