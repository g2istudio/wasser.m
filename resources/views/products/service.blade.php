@php($warranty = \App\Support\Care::warranty($product))
@php($supply = \App\Support\Care::supply($product))
@php($service = \App\Support\Care::service($product))
<section class="wm-panel" id="garantie">
<h2 data-de="Garantie &amp; Service" data-en="Warranty &amp; service">Garantie &amp; Service</h2>
<table class="spec-table">
<tr><td data-de="Garantie" data-en="Warranty">Garantie</td>@if ($warranty)<td data-de="{{ $warranty }}" data-en="{{ \App\Support\Care::english($warranty) }}">{{ $warranty }}</td>@else<td class="care-weak" data-de="keine Herstellerangabe" data-en="no manufacturer information">keine Herstellerangabe</td>@endif</tr>
<tr><td data-de="Ersatzteile lieferbar" data-en="Spare parts supplied">Ersatzteile lieferbar</td>@if ($supply)<td data-de="{{ $supply }}" data-en="{{ \App\Support\Care::english($supply) }}">{{ $supply }}</td>@else<td class="care-weak" data-de="keine Herstellerangabe" data-en="no manufacturer information">keine Herstellerangabe</td>@endif</tr>
@if ($service)
<tr><td data-de="Kundendienst" data-en="Customer service">Kundendienst</td><td>@isset($service['phone'])<a href="tel:{{ preg_replace('/(?!^\+)\D/', '', $service['phone']) }}">{{ $service['phone'] }}</a><br>@endisset @isset($service['email'])<a href="mailto:{{ $service['email'] }}">{{ $service['email'] }}</a><br>@endisset @isset($service['url'])<a href="{{ $service['url'] }}" rel="nofollow noopener" target="_blank" data-de="Kontaktseite des Herstellers" data-en="Manufacturer's contact page">Kontaktseite des Herstellers</a>@endisset</td></tr>
@endif
</table>
<p class="wm-note" data-de="Zusätzlich gilt beim Kauf vom Händler in der EU die gesetzliche Gewährleistung von zwei Jahren." data-en="When you buy from a dealer in the EU, the statutory two-year guarantee applies in addition.">Zusätzlich gilt beim Kauf vom Händler in der EU die gesetzliche Gewährleistung von zwei Jahren.</p>
</section>
