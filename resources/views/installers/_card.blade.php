<article class="professional-card directory-professional-card">
<a class="professional-cover" href="/professionals/{{ $i->slug }}">@if ($i->imageUrl())<img src="{{ $i->imageUrl() }}" alt="{{ $i->name }}" loading="lazy">@endif @if ($i->sample)<span class="sample-label">Musterprofil</span>@elseif ($i->verified)<span class="sample-label verified-label">✔ Geprüft</span>@endif</a>
<div class="professional-card-body">
<div class="professional-heading"><div><span class="professional-type">{{ $i->type }}</span><h3><a href="/professionals/{{ $i->slug }}">{{ $i->name }}</a></h3></div>@if ($i->rating)<div class="professional-rating">★ {{ number_format($i->rating, 1, ',', '') }}<span>{{ $i->reviews_count }} {{ $i->sample ? 'Musterbewertung' : 'Bewertungen' }}</span></div>@endif</div>
<div class="professional-location">📍 {{ $i->city }}@if ($i->area) · {{ $i->area }}@endif @if ($i->radius_km) · bis {{ $i->radius_km }} km @endif</div>
<div class="directory-specialties">@foreach ($i->specialties ?? [] as $s)<span>{{ $s }}</span>@endforeach</div>
@if ($i->services)
<div class="professional-services"><h4 data-de="Leistungen &amp; Richtpreise" data-en="Services &amp; guide prices">Leistungen &amp; Richtpreise</h4><ul>@foreach ($i->services as $s)<li><span>{{ $s['name'] ?? '' }}</span><b>{{ $s['price'] ?? '' }}</b></li>@endforeach</ul>@if ($i->price_note)<small>{{ $i->price_note }}</small>@endif</div>
@endif
<div class="directory-card-actions"><a class="btn primary small" href="/professionals/{{ $i->slug }}{{ request('product') ? '?product='.urlencode(request('product')) : '' }}#anfrage" data-de="Angebot anfragen" data-en="Request a quote">Angebot anfragen</a><a class="btn small" href="/professionals/{{ $i->slug }}" data-de="Profil" data-en="Profile">Profil</a></div>
</div>
</article>
