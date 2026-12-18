@php($en = ($locale ?? 'de') === 'en')
<div class="topbar"><div class="container"><span>{{ $en ? 'Independent water technology database' : 'Unabhängige Datenbank für Wassertechnologie' }}</span><span>{{ $tagline ?: ($en ? 'Reviews · Comparisons · Laboratory data' : 'Erfahrungen · Vergleiche · Labordaten') }}</span></div></div>
