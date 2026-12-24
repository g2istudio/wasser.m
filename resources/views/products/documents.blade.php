@php($docs = \App\Support\ProductDocuments::links($product))
@php($videos = \App\Support\Care::videos($product))
@if ($docs || $videos)
@php($docFacts = \App\Support\ProductDocuments::facts($product))
<section class="wm-panel" id="dokumente">
<h2 data-de="Anleitung, Datenblatt &amp; Videos" data-en="Manual, data sheet &amp; videos">Anleitung, Datenblatt &amp; Videos</h2>
<ul class="cert-list">
@foreach ($docs as $d)
<li><a href="{{ $d['url'] }}" rel="nofollow noopener" target="_blank"><b>{{ $d['title'] }}</b></a>
<small><span data-de="{{ $d['type_de'] }}" data-en="{{ $d['type_en'] }}">{{ $d['type_de'] }}</span> · {{ $d['note'] }}</small></li>
@endforeach
@foreach ($videos as $v)
<li><a href="{{ $v['url'] }}" rel="nofollow noopener" target="_blank"><b>▶ {{ $v['title'] }}</b></a>
<small><span data-de="Video: {{ $v['de'] }}" data-en="Video: {{ $v['en'] }}">Video: {{ $v['de'] }}</span></small></li>
@endforeach
</ul>
@if ($docFacts)
<h3 data-de="Weitere Angaben aus den Dokumenten" data-en="More details from the documents">Weitere Angaben aus den Dokumenten</h3>
<table class="spec-table">
@foreach ($docFacts as $f)
<tr><td data-de="{{ $f['de'] }}" data-en="{{ $f['en'] }}">{{ $f['de'] }}</td><td><span data-de="{{ $f['value_de'] }}" data-en="{{ $f['value_en'] }}">{{ $f['value_de'] }}</span> <small><a href="{{ $f['url'] }}" rel="nofollow noopener" target="_blank" data-de="Quelle" data-en="Source">Quelle</a></small></td></tr>
@endforeach
</table>
<p class="meta" data-de="Herstellerangaben, automatisch aus den PDF-Dokumenten gelesen. Maßgeblich ist das Originaldokument." data-en="Manufacturer information, read automatically from the PDF documents. The original document prevails.">Herstellerangaben, automatisch aus den PDF-Dokumenten gelesen. Maßgeblich ist das Originaldokument.</p>
@endif
</section>
@endif
