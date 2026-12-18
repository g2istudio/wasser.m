@php($p = $alert->product)
@if ($alert->locale === 'en')
Good news: {{ $p->fullName() }} now costs {{ number_format($p->price, 0, ',', '.') }} € (before: {{ number_format($oldPrice, 0, ',', '.') }} €).

{{ config('wasser.site_url') }}/products/{{ $p->slug }}

Unsubscribe: {{ url('/preisalarm/abmelden/'.$alert->token) }}
@else
Gute Nachricht: {{ $p->fullName() }} kostet jetzt {{ number_format($p->price, 0, ',', '.') }} € (vorher: {{ number_format($oldPrice, 0, ',', '.') }} €).

{{ config('wasser.site_url') }}/products/{{ $p->slug }}

Abmelden: {{ url('/preisalarm/abmelden/'.$alert->token) }}
@endif
