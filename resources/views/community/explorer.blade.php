@php
    $isEn = app()->getLocale() === 'en';
    $active = array_filter($filters);
    $n = $reviews->total();
@endphp
<section class="section community-explorer" id="erfahrungen" aria-labelledby="explorer-title">
<h2 id="explorer-title">{{ $isEn ? 'Read experiences' : 'Erfahrungen lesen' }}</h2>
<form class="community-filter" method="get" action="{{ $path }}" role="search">
<label class="community-filter-q"><span>{{ $isEn ? 'Device, brand or keyword' : 'Gerät, Marke oder Stichwort' }}</span><input type="search" name="q" maxlength="80" value="{{ $filters['q'] }}" placeholder="{{ $isEn ? 'e.g. Waterdrop, pump, app' : 'z. B. Waterdrop, Pumpe, App' }}"></label>
<label><span>{{ $isEn ? 'Type of device' : 'Gerätetyp' }}</span><select name="kategorie"><option value="">{{ $isEn ? 'All types' : 'Alle Gerätetypen' }}</option>
@foreach ($categories as $c)
<option value="{{ $c->slug }}" @selected($filters['kategorie'] === $c->slug)>{{ $isEn ? $c->name_en : $c->name_de }} ({{ $categoryCounts[$c->id] }})</option>
@endforeach
</select></label>
<label><span>{{ $isEn ? 'Rating' : 'Bewertung' }}</span><select name="sterne"><option value="">{{ $isEn ? 'All' : 'Alle' }}</option><option value="gut" @selected($filters['sterne'] === 'gut')>{{ $isEn ? '4 and 5 stars' : '4 und 5 Sterne' }}</option><option value="kritisch" @selected($filters['sterne'] === 'kritisch')>{{ $isEn ? '1 to 3 stars' : '1 bis 3 Sterne' }}</option></select></label>
<label><span>{{ $isEn ? 'Order' : 'Reihenfolge' }}</span><select name="sort"><option value="">{{ $isEn ? 'Newest first' : 'Neueste zuerst' }}</option><option value="kritisch" @selected($filters['sort'] === 'kritisch')>{{ $isEn ? 'Critical first' : 'Kritische zuerst' }}</option><option value="hilfreich" @selected($filters['sort'] === 'hilfreich')>{{ $isEn ? 'Most helpful first' : 'Hilfreichste zuerst' }}</option></select></label>
<button class="btn primary" type="submit">{{ $isEn ? 'Show' : 'Anzeigen' }}</button>
</form>
<p class="community-count" role="status"><b>{{ $n }} {{ $isEn ? ($n === 1 ? 'experience' : 'experiences') : ($n === 1 ? 'Erfahrung' : 'Erfahrungen') }}</b>@if ($active) · <a class="link" href="{{ $path }}#erfahrungen" data-explorer-link>{{ $isEn ? 'Reset filters' : 'Filter zurücksetzen' }}</a>@endif</p>
@if ($reviews->isEmpty())
<div class="community-empty"><p>{{ $active ? ($isEn ? 'Nothing found for this selection. Try another word or reset the filters.' : 'Zu dieser Auswahl gibt es nichts. Versuchen Sie ein anderes Wort oder setzen Sie die Filter zurück.') : ($isEn ? 'There are no published reviews yet. Yours can be the first.' : 'Es gibt noch keine veröffentlichten Bewertungen. Ihre kann die erste sein.') }}</p></div>
@else
<div class="community-list">
@foreach ($reviews as $r)
@php($date = $r->isExternal() ? $r->source_date : $r->created_at)
<article class="rich-review-card community-card">
<a class="community-device" href="/products/{{ $r->product->slug }}"><img src="{{ $r->product->imageUrl() }}" alt="" width="56" height="56" loading="lazy" decoding="async"><span><b>{{ $r->product->fullName() }}</b><small>{{ $r->product->category ? ($isEn ? $r->product->category->name_en : $r->product->category->name_de) : $r->product->category_label }}</small></span></a>
@if ($r->rating)
<div class="community-stars" role="img" aria-label="{{ $r->rating }} {{ $isEn ? 'of 5 stars' : 'von 5 Sternen' }}">{{ $r->stars() }}</div>
@endif
<p>{{ $isEn && $r->body_en ? $r->body_en : $r->body }}</p>
@if (! $r->isExternal() && ($r->pros || $r->cons))
<ul class="community-points">@foreach ($r->pros ?? [] as $x)<li>+ {{ $x }}</li>@endforeach @foreach ($r->cons ?? [] as $x)<li>− {{ $x }}</li>@endforeach</ul>
@endif
@if ($tags = array_diff($reviewTopics[$r->id] ?? [], [$topic]))
<p class="community-tags">@foreach ($tags as $tag)<a href="/community/{{ $tag }}">{{ \App\Support\CommunityTopics::text($tag)['name'] }}</a>@endforeach</p>
@endif
<div class="review-footer"><button type="button" class="helpful-btn" data-review-id="{{ $r->id }}" data-helpful-id="srv-{{ $r->id }}" data-helpful-count="{{ $r->helpful }}">👍 <span>{{ $r->helpful }}</span> {{ $isEn ? 'helpful' : 'hilfreich' }}</button><span>@unless ($r->isExternal()){{ $r->author }}@if ($date) · @endif @endunless @if ($date)<time datetime="{{ $date->toDateString() }}">{{ $date->format($isEn ? 'j M Y' : 'd.m.Y') }}</time>@endif</span></div>
</article>
@endforeach
</div>
@if ($reviews->hasPages())
<nav class="community-pages" aria-label="{{ $isEn ? 'Pages' : 'Seiten' }}">
@if ($reviews->previousPageUrl())<a class="btn" rel="prev" data-explorer-link href="{{ $reviews->previousPageUrl() }}#erfahrungen">← {{ $isEn ? 'Back' : 'Zurück' }}</a>@endif
<span>{{ $isEn ? 'Page' : 'Seite' }} {{ $reviews->currentPage() }} {{ $isEn ? 'of' : 'von' }} {{ $reviews->lastPage() }}</span>
@if ($reviews->nextPageUrl())<a class="btn" rel="next" data-explorer-link href="{{ $reviews->nextPageUrl() }}#erfahrungen">{{ $isEn ? 'Next' : 'Weiter' }} →</a>@endif
</nav>
@endif
@endif
</section>
