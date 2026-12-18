@php($p = $alert->product)
@if ($alert->locale === 'en')
Hello,

please confirm that you want to be notified when the price of {{ $p->fullName() }} drops{{ $alert->target_price ? ' to '.number_format($alert->target_price, 0, ',', '.').' € or less' : '' }}:

{{ url('/preisalarm/bestaetigen/'.$alert->token) }}

If you did not request this, simply ignore this email.
@else
Hallo,

bitte bestätigen Sie, dass wir Sie benachrichtigen sollen, wenn der Preis von {{ $p->fullName() }} sinkt{{ $alert->target_price ? ' (auf '.number_format($alert->target_price, 0, ',', '.').' € oder weniger)' : '' }}:

{{ url('/preisalarm/bestaetigen/'.$alert->token) }}

Wenn Sie das nicht angefordert haben, ignorieren Sie diese E-Mail einfach.
@endif

WASSER.MARKET – {{ config('wasser.site_url') }}
