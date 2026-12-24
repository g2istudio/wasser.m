@php($isEn = app()->getLocale() === 'en')
<div class="article-grid">
@foreach ([
    ['reverse-osmosis', 'Umkehrosmose', 'Reverse osmosis', 'Wie die Membran arbeitet, was sie entfernt und was der Betrieb kostet.', 'How the membrane works, what it removes and what it costs to run.'],
    ['activated-carbon', 'Aktivkohlefilter', 'Activated carbon filters', 'Was Aktivkohle bindet, welche Bauarten es gibt und wann sie getauscht wird.', 'What carbon adsorbs, which types exist and when to replace them.'],
    ['ion-exchange', 'Ionenaustausch und Enthärtung', 'Ion exchange and softening', 'So wird hartes Wasser weich, und das bedeutet die Regeneration.', 'How hard water becomes soft, and what regeneration means.'],
    ['pfas-drinking-water', 'PFAS im Trinkwasser', 'PFAS in drinking water', 'Wie PFAS gemessen werden und welche Filter dagegen helfen.', 'How PFAS are measured and which filters help.'],
    ['tds', 'TDS-Wert verstehen', 'Understanding TDS', 'Was der Messwert aussagt und was nicht.', 'What the reading tells you and what it does not.'],
    ['uv-c-water', 'UV-C-Desinfektion', 'UV-C disinfection', 'Wann UV-Licht sinnvoll ist und welche Wartung nötig ist.', 'When UV light makes sense and which maintenance it needs.'],
] as [$slug, $de, $en, $deText, $enText])
<a class="card article-card" href="/articles/{{ $slug }}"><h3>{{ $isEn ? $en : $de }}</h3><p>{{ $isEn ? $enText : $deText }}</p></a>
@endforeach
</div>
