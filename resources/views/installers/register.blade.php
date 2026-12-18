@php($site = config('wasser.site_url'))
@extends('layouts.site', [
    'title' => 'Fachbetrieb kostenlos eintragen | WASSER.MARKET',
    'description' => 'Tragen Sie Ihren Sanitär- oder Wassertechnik-Betrieb kostenlos ins WASSER.MARKET-Verzeichnis ein und erhalten Sie Anfragen aus Ihrer Region.',
    'stylesheets' => ['/assets/css/core.css', '/assets/css/content.css'],
])

@push('head')
<link rel="canonical" href="{{ $site }}/professionals/eintragen">
@endpush

@section('main')
<main>
<div class="container">
<div class="breadcrumbs"><a href="/">Startseite</a> / <a href="/professionals">Profis</a> / <span data-de="Betrieb eintragen" data-en="List your business">Betrieb eintragen</span></div>
<div class="page-head"><h1 data-de="Fachbetrieb kostenlos eintragen" data-en="List your business for free">Fachbetrieb kostenlos eintragen</h1>
<p class="lead" data-de="Wir prüfen jeden Eintrag vor der Veröffentlichung. Anfragen aus Ihren PLZ-Gebieten leiten wir per E-Mail an Sie weiter." data-en="We check every listing before publishing. Requests from your postcode areas are forwarded to you by email.">Wir prüfen jeden Eintrag vor der Veröffentlichung. Anfragen aus Ihren PLZ-Gebieten leiten wir per E-Mail an Sie weiter.</p></div>
<section class="wm-panel installer-request">
@if (session('installer_ok'))
<div class="form-success" role="status" data-de="Danke! Ihr Eintrag wird geprüft. Wir melden uns per E-Mail." data-en="Thank you! Your listing will be checked. We will contact you by email.">Danke! Ihr Eintrag wird geprüft. Wir melden uns per E-Mail.</div>
@endif
@if ($errors->any())
<div class="form-error" role="alert">@foreach ($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>
@endif
<form method="post" action="/professionals/eintragen" class="installer-form">
@csrf
<input type="text" name="website_hp" class="hp" tabindex="-1" autocomplete="off" aria-hidden="true">
<label><span data-de="Firmenname" data-en="Company name">Firmenname</span><input name="name" required maxlength="191" value="{{ old('name') }}"></label>
<label><span data-de="Art des Betriebs" data-en="Type of business">Art des Betriebs</span><input name="type" maxlength="120" value="{{ old('type') }}" placeholder="z. B. Meisterbetrieb Sanitär"></label>
<label><span data-de="Stadt" data-en="City">Stadt</span><input name="city" required maxlength="120" value="{{ old('city') }}"></label>
<label><span data-de="Bundesland / Region" data-en="State / region">Bundesland / Region</span><input name="region" maxlength="120" value="{{ old('region') }}"></label>
<label><span data-de="PLZ-Gebiete (z. B. 60, 61, 65)" data-en="Postcode areas (e.g. 60, 61, 65)">PLZ-Gebiete (z. B. 60, 61, 65)</span><input name="plz_prefixes" required maxlength="200" value="{{ old('plz_prefixes') }}"></label>
<label><span data-de="Umkreis in km" data-en="Radius in km">Umkreis in km</span><input type="number" name="radius_km" min="1" max="500" value="{{ old('radius_km') }}"></label>
<fieldset class="wide"><legend data-de="Spezialisierungen" data-en="Specialties">Spezialisierungen</legend>
@foreach (['Umkehrosmose', 'Direct-Flow-RO', 'Wasserfilter', 'Enthärtung', 'Hauswasserfilter', 'Wartung', 'Hygieneservice', 'Wasseranalyse'] as $s)
<label class="check"><input type="checkbox" name="specialties[]" value="{{ $s }}" @checked(in_array($s, old('specialties', []), true))> {{ $s }}</label>
@endforeach
</fieldset>
<label class="wide"><span data-de="Über den Betrieb" data-en="About the business">Über den Betrieb</span><textarea name="about" rows="4" maxlength="3000">{{ old('about') }}</textarea></label>
<label><span data-de="E-Mail für Anfragen" data-en="Email for requests">E-Mail für Anfragen</span><input type="email" name="email" required maxlength="191" value="{{ old('email') }}"></label>
<label><span data-de="Telefon" data-en="Phone">Telefon</span><input name="phone" maxlength="40" value="{{ old('phone') }}"></label>
<label><span data-de="Website" data-en="Website">Website</span><input type="url" name="website" maxlength="191" value="{{ old('website') }}" placeholder="https://"></label>
<label class="wide check"><input type="checkbox" name="consent" value="1" required> <span data-de="Ich bestätige, dass die Angaben korrekt sind und ich den Betrieb vertreten darf." data-en="I confirm the details are correct and I may represent the business.">Ich bestätige, dass die Angaben korrekt sind und ich den Betrieb vertreten darf.</span></label>
<button class="btn primary" type="submit" data-de="Eintrag einreichen" data-en="Submit listing">Eintrag einreichen</button>
</form>
</section>
</div>
</main>
@endsection
