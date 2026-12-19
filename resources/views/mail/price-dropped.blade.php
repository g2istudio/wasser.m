@php($p = $alert->product)
@if ($alert->locale === 'en')
Good news: {{ $p->fullName() }} now costs {{ $p->money($p->price) }} (before: {{ $p->money($oldPrice) }}).

{{ config('wasser.site_url') }}/products/{{ $p->slug }}

Unsubscribe: {{ url('/preisalarm/abmelden/'.$alert->token) }}
@else
Gute Nachricht: {{ $p->fullName() }} kostet jetzt {{ $p->money($p->price) }} (vorher: {{ $p->money($oldPrice) }}).

{{ config('wasser.site_url') }}/products/{{ $p->slug }}

Abmelden: {{ url('/preisalarm/abmelden/'.$alert->token) }}
@endif
