@php use App\Support\CatalogFilters; @endphp
<details class="panel catalog-filters" id="catalogFilters" open>
<summary><span data-de="Was soll das Gerät können?" data-en="What should the device do?">Was soll das Gerät können?</span> <b class="catalog-filters-active" id="catalogFiltersActive" hidden></b></summary>
<div class="catalog-filters-grid">
@foreach (CatalogFilters::GROUPS as [$de, $en, $options])
<fieldset><legend data-de="{{ $de }}" data-en="{{ $en }}">{{ $de }}</legend>
@foreach ($options as $key => [$ode, $oen])
<label class="feature-option"><input type="checkbox" name="filters" value="{{ $key }}"><span data-de="{{ $ode }}" data-en="{{ $oen }}">{{ $ode }}</span><i class="option-count"></i></label>
@endforeach
</fieldset>
@endforeach
<fieldset><legend data-de="Zahl der Filterstufen" data-en="Number of filter stages">Zahl der Filterstufen</legend>
@foreach (CatalogFilters::STAGES as $n)
<label class="feature-option"><input type="checkbox" name="stages" value="{{ $n }}">@if ($loop->last)<span data-de="{{ $n }} und mehr" data-en="{{ $n }} or more">{{ $n }} und mehr</span>@else<span>{{ $n }}</span>@endif<i class="option-count"></i></label>
@endforeach
</fieldset>
</div>
<p class="catalog-filters-note" data-de="Angezeigt werden Geräte mit einer Herstellerangabe oder einer dafür ausgelegten Filtertechnik. Modelle ohne Angabe erscheinen bei dieser Auswahl nicht." data-en="Shown are devices with a manufacturer statement or a filter technology made for the purpose. Models without this information do not appear in the selection.">Angezeigt werden Geräte mit einer Herstellerangabe oder einer dafür ausgelegten Filtertechnik. Modelle ohne Angabe erscheinen bei dieser Auswahl nicht.</p>
</details>
