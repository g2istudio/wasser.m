@php($c = config('wasser.company'))
@php($isEn = app()->getLocale() === 'en')
<address class="legal-address">
<strong>{{ $c['name'] }}</strong><br>
@if ($c['owner']){{ $isEn ? 'Owner' : 'Inhaber/in' }}: {{ $c['owner'] }}<br>@endif
@if ($c['street']){{ $c['street'] }}<br>@endif
{{ $c['city'] }}<br>
{{ $isEn ? $c['country_en'] : $c['country_de'] }}
</address>
<p>E-Mail: <a href="mailto:{{ $c['email'] }}">{{ $c['email'] }}</a>@if ($c['phone'])<br>{{ $isEn ? 'Phone' : 'Telefon' }}: {{ $c['phone'] }}@endif</p>
