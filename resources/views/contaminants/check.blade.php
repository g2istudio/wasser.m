{{-- Compares a value from the water report with the limit: $only (key) or null for a list of all. Works in the browser, nothing is sent. --}}
@php($values = \App\Support\Contaminants::checkable($only ?? null))
@if ($values)
<section class="wm-panel cont-check" data-cont-check data-values="{{ json_encode($values, JSON_UNESCAPED_UNICODE) }}">
<h2>{{ $isEn ? 'Check your value' : 'Ihren Messwert prüfen' }}</h2>
<p>{{ $isEn ? 'Enter the value from the analysis of your water supplier or laboratory.' : 'Tragen Sie den Wert aus der Analyse Ihres Versorgers oder Labors ein.' }}</p>
<div class="cont-check-form">
@if (count($values) > 1)
<label><span>{{ $isEn ? 'Substance' : 'Stoff' }}</span><select data-key>@foreach (collect($values)->sortBy(fn ($v) => \Illuminate\Support\Str::ascii($v[0]), SORT_FLAG_CASE | SORT_STRING) as $k => $v)<option value="{{ $k }}" @selected($k === 'nitrat')>{{ $v[0] }}</option>@endforeach</select></label>
@endif
<label><span>{{ $isEn ? 'Value' : 'Messwert' }}</span><input data-value type="text" inputmode="decimal" autocomplete="off" placeholder="{{ $isEn ? 'e.g. 0.5' : 'z. B. 0,5' }}"></label>
<label><span>{{ $isEn ? 'Unit' : 'Einheit' }}</span><select data-unit><option value="1">mg/l</option><option value="0.001">µg/l</option><option value="0.000001">ng/l</option></select></label>
</div>
<p class="cont-check-result" data-result role="status" hidden></p>
</section>
@endif
