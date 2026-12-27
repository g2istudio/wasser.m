{{-- Two ways to the right filter: by device (brand, then model) or by article number. --}}
@php($isEn = app()->getLocale() === 'en')
<div class="filter-finder">
<form class="wm-form" method="get" action="/ersatzfilter#ergebnis" id="filterDevice">
<h2>{{ $isEn ? 'By device' : 'Nach Gerät' }}</h2>
<label>{{ $isEn ? 'Brand' : 'Marke' }}
<select name="marke" required>
<option value="">{{ $isEn ? 'Choose a brand' : 'Marke wählen' }}</option>
@foreach (\App\Support\FilterCatalog::brands() as $b)
<option value="{{ $b['slug'] }}" @selected(($brandSlug ?? '') === $b['slug'])>{{ $b['name'] }}</option>
@endforeach
</select></label>
<label>{{ $isEn ? 'Model' : 'Modell' }}
<select name="geraet" disabled data-choose="{{ $isEn ? 'Choose a model' : 'Modell wählen' }}" data-current="{{ $deviceSlug ?? '' }}"><option value="">{{ $isEn ? 'Choose a model' : 'Modell wählen' }}</option></select></label>
<button class="btn primary" type="submit">{{ $isEn ? 'Show filters' : 'Filter anzeigen' }}</button>
</form>
<form class="wm-form" method="get" action="/ersatzfilter#ergebnis" role="search">
<h2>{{ $isEn ? 'By article number or name' : 'Nach Artikelnummer oder Name' }}</h2>
<label>{{ $isEn ? 'Number on the old filter' : 'Nummer auf dem alten Filter' }}
<input type="search" name="q" value="{{ $q ?? '' }}" maxlength="100" required placeholder="{{ $isEn ? 'e.g. 1065553 or RO-50S' : 'z. B. 1065553 oder RO-50S' }}"></label>
<button class="btn primary" type="submit">{{ $isEn ? 'Search' : 'Suchen' }}</button>
<p class="wm-note">{{ $isEn ? 'The number is usually printed on the label of the cartridge or stated in the manual.' : 'Die Nummer steht meist auf dem Etikett der Kartusche oder in der Anleitung.' }}</p>
</form>
</div>
@push('scripts')
<script>
(function(){
 var form=document.getElementById('filterDevice');if(!form)return;
 var brand=form.elements.marke,model=form.elements.geraet,data=null;
 function fill(){
  var list=(data&&data[brand.value])||[];
  model.replaceChildren(new Option(model.dataset.choose,''));
  list.forEach(function(d){model.add(new Option(d[1],d[0],false,d[0]===model.dataset.current))});
  model.disabled=!list.length;
 }
 function load(){
  if(!brand.value||data){fill();return}
  fetch('/data/filter-devices.json').then(function(r){return r.json()}).then(function(j){data=j;fill()}).catch(function(){});
 }
 brand.addEventListener('change',load);
 model.addEventListener('change',function(){if(model.value)form.requestSubmit?form.requestSubmit():form.submit()});
 form.addEventListener('submit',function(){  // the model alone names the device
  if(!model.value)return;
  brand.disabled=true;setTimeout(function(){brand.disabled=false},0);
 });
 load();
})();
</script>
@endpush
