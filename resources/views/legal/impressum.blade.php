@php($c = config('wasser.company'))
@php($isEn = app()->getLocale() === 'en')
@extends('layouts.site', ['locale' => app()->getLocale(), 'title' => 'Impressum | WASSER.MARKET', 'description' => 'Impressum von WASSER.MARKET: Anbieter, Kontakt und Hinweise zu Inhalten, Produktdaten und Marken.'])

@push('head')
<link rel="canonical" href="{{ config('wasser.site_url') }}/impressum">
<meta name="robots" content="index,follow">
<meta name="wm-description-en" content="Legal notice of WASSER.MARKET: provider, contact and notes on content, product data and trademarks.">
@endpush

@section('main')
<main>
<div class="container legal-page">
<div class="breadcrumbs"><a href="/">{{ $isEn ? 'Home' : 'Startseite' }}</a> / {{ $isEn ? 'Legal notice' : 'Impressum' }}</div>
<h1>{{ $isEn ? 'Legal notice' : 'Impressum' }}</h1>
<h2>{{ $isEn ? 'Provider of this website' : 'Anbieter dieser Website' }}</h2>
@include('legal._address')
@if ($c['register'])
<h2>{{ $isEn ? 'Registration' : 'Registereintrag' }}</h2>
<p>{{ $c['register'] }}</p>
@endif
<h2>{{ $isEn ? 'Responsible for the content' : 'Verantwortlich für den Inhalt' }}</h2>
<p>{{ $c['owner'] ?: $c['name'] }}, {{ $isEn ? 'address as above' : 'Anschrift wie oben' }}</p>
@if ($isEn)
<h2>What this website is</h2>
<p>WASSER.MARKET is a database for water technology. We do not sell the listed devices. Orders are placed with the shops and manufacturers we link to, and their terms apply.</p>
<h2>Product data and prices</h2>
<p>Technical data and prices come from manufacturers, shops and public documents. They can be out of date or incomplete. Please check them with the seller before you buy. If you find a mistake, write to us and we will correct it.</p>
<h2>External links</h2>
<p>We checked linked pages when the link was set. Their operators are responsible for the content. If we learn that a linked page breaks the law, we remove the link.</p>
<h2>Trademarks and pictures</h2>
<p>Product names, logos and product pictures belong to their owners and are used to identify the products. If you hold rights and want something changed or removed, please contact us.</p>
<h2>Consumer dispute resolution</h2>
<p>We are neither obliged nor willing to take part in dispute resolution proceedings before a consumer arbitration board.</p>
@else
<h2>Was diese Website ist</h2>
<p>WASSER.MARKET ist eine Datenbank für Wassertechnologie. Wir verkaufen die gezeigten Geräte nicht. Bestellungen erfolgen bei den verlinkten Shops und Herstellern zu deren Bedingungen.</p>
<h2>Produktdaten und Preise</h2>
<p>Technische Daten und Preise stammen von Herstellern, aus Shops und aus öffentlichen Dokumenten. Sie können veraltet oder unvollständig sein. Bitte prüfen Sie sie vor dem Kauf beim Verkäufer. Wenn Sie einen Fehler finden, schreiben Sie uns, dann korrigieren wir ihn.</p>
<h2>Externe Links</h2>
<p>Verlinkte Seiten haben wir beim Setzen des Links geprüft. Für ihre Inhalte sind die jeweiligen Betreiber verantwortlich. Erfahren wir von Rechtsverstößen, entfernen wir den Link.</p>
<h2>Marken und Bilder</h2>
<p>Produktnamen, Logos und Produktbilder gehören ihren Inhabern und dienen der Kennzeichnung der Produkte. Wenn Sie Rechte daran haben und eine Änderung oder Löschung wünschen, melden Sie sich bitte bei uns.</p>
<h2>Verbraucherstreitbeilegung</h2>
<p>Wir sind nicht bereit und nicht verpflichtet, an Streitbeilegungsverfahren vor einer Verbraucherschlichtungsstelle teilzunehmen.</p>
@endif
</div>
</main>
@endsection
