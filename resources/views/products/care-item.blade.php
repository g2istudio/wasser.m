@php($image = $f->imageUrl())
@php($type = \App\Models\ReplacementFilter::TYPES[$f->filter_type] ?? null)
@php($filterPage = \App\Support\FilterCatalog::urlOf($f))
<li class="care-item">
<div class="care-photo">@if ($image)<img src="{{ $image }}" alt="{{ $f->name }}" loading="lazy" width="76" height="76">@else<span aria-hidden="true">{{ $f->kind === 'part' ? '⚙' : '◍' }}</span>@endif</div>
<div><b>@if ($filterPage)<a href="{{ $filterPage }}">{{ $f->name }}</a>@else{{ $f->name }}@endif</b>
<small>@if ($type)<span data-de="{{ $f->filter_type }}" data-en="{{ $type }}">{{ $f->filter_type }}</span>@endif @if ($type && $f->model_number) · @endif @if ($f->model_number)<span data-de="Art.-Nr." data-en="Item no.">Art.-Nr.</span> {{ $f->model_number }}@endif @if ($f->pack_size > 1) · <span data-de="Packung mit {{ $f->pack_size }} Stück" data-en="Pack of {{ $f->pack_size }}">Packung mit {{ $f->pack_size }} Stück</span>@endif</small>
@if ($f->interval())
<span class="care-interval" data-de="Wechsel: alle {{ $f->interval() }}" data-en="Change: every {{ $f->interval('en') }}">Wechsel: alle {{ $f->interval() }}</span>
@elseif ($f->kind === 'filter' && $f->filter_type !== 'Salz')
<span class="care-interval is-open" data-de="Wechselintervall: keine Herstellerangabe" data-en="Change interval: not stated by the manufacturer">Wechselintervall: keine Herstellerangabe</span>
@endif
@if ($f->kind === 'filter' && ! $f->counts)<small data-de="Alternative oder Zubehör, nicht in den Jahreskosten" data-en="Alternative or accessory, not in the yearly cost">Alternative oder Zubehör, nicht in den Jahreskosten</small>@endif</div>
<div class="care-buy">
@if ($f->priceLabel())<strong>{{ $f->priceLabel() }}</strong>@else<small data-de="Preis nicht veröffentlicht" data-en="Price not published">Preis nicht veröffentlicht</small>@endif
@if ($f->buyUrl())<a class="btn small" href="{{ $f->buyUrl() }}" rel="nofollow noopener" target="_blank" @if ($f->price !== null) data-de="Kaufen" data-en="Buy">Kaufen @else data-de="Zum Anbieter" data-en="To the supplier">Zum Anbieter @endif</a>@endif
</div>
</li>
