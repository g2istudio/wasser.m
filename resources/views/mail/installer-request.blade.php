Neue Anfrage über WASSER.MARKET

Fachbetrieb: {{ $req->installer?->name ?? 'kein bestimmter Betrieb (Vermittlung)' }}
Name: {{ $req->name }}
E-Mail: {{ $req->email }}
Telefon: {{ $req->phone ?: '–' }}
PLZ: {{ $req->plz }}
Anliegen: {{ $req->need ?: '–' }}
@if ($req->product)
Gerät: {{ $req->product->fullName() }} ({{ config('wasser.site_url') }}/products/{{ $req->product->slug }})
@endif

{{ $req->message }}

Bitte antworten Sie direkt an {{ $req->email }}.
