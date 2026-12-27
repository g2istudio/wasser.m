{{-- Links to the reference pages inside guides: $keys, $method (key of Contaminants::METHODS or null), optional $all for /knowledge. --}}
@php
    use App\Support\Contaminants;
    $isEn = app()->getLocale() === 'en';
    $title = ! empty($all) ? ($isEn ? 'Contaminants in drinking water from A to Z' : 'Schadstoffe im Trinkwasser von A bis Z')
        : ($method ? ($isEn ? Contaminants::METHODS[$method][1].': works well against' : Contaminants::METHODS[$method][0].': wirkt gut gegen')
            : ($isEn ? 'Limits, sources and tested devices' : 'Grenzwert, Herkunft und passende Geräte'));
    $links = collect($keys)->mapWithKeys(fn ($k) => [$k => Contaminants::text($k)['name']])->sortBy(fn ($n) => \Illuminate\Support\Str::ascii($n), SORT_FLAG_CASE | SORT_STRING);
@endphp
<section class="section"><div class="container">
<h2>{{ $title }}</h2>
<p>@foreach ($links as $k => $name)<a class="btn small" style="margin:0 6px 8px 0" href="{{ Contaminants::url($k) }}">{{ $name }}</a>@endforeach</p>
<p><a href="/schadstoffe" style="color:#075fae">{{ $isEn ? 'All contaminants with limits and suitable filters' : 'Alle Stoffe mit Grenzwerten und passenden Filtern' }} →</a></p>
</div></section>
