@php($isEn = app()->getLocale() === 'en')
@foreach ($reviews as $r)
<article class="review"><b>{{ $r->title ?: $r->product->fullName() }}</b><div class="rating" aria-label="{{ $r->rating }}/5">{{ str_repeat('★', (int) $r->rating).str_repeat('☆', 5 - (int) $r->rating) }}</div><p>{{ \Illuminate\Support\Str::limit($r->body, 320) }}</p><p class="meta">{{ $r->author }} · {{ $r->created_at->format('d.m.Y') }} · <a class="link" href="/products/{{ $r->product->slug }}">{{ $r->product->fullName() }}</a></p></article>
@endforeach
