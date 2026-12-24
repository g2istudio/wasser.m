@php($names = \App\Models\Product::whereIn('slug', collect($pairs)->flatMap(fn ($p) => explode('-vs-', $p))->unique())->get()->mapWithKeys(fn ($p) => [$p->slug => $p->fullName()]))
<ul class="versus-links">
@foreach ($pairs as $pair)
@php([$x, $y] = explode('-vs-', $pair))
<li><a href="/vergleich/{{ $pair }}">{{ $names[$x] ?? $x }} vs. {{ $names[$y] ?? $y }}</a></li>
@endforeach
</ul>
