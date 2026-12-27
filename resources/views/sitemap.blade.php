{!! '<'.'?xml version="1.0" encoding="UTF-8"?>' !!}
<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9" xmlns:image="http://www.google.com/schemas/sitemap-image/1.1">
@foreach ($pages as $page)
@php($img = $page->pageable instanceof \App\Models\Product ? $page->pageable->imageUrl() : null)
@php($isTwin = $page->locale === 'en' && str_ends_with($page->path, '-en'))
@php($deLoc = $isTwin ? null : $site.'/'.$page->path)
@php($enLoc = $site.'/en'.($isTwin ? '/'.substr($page->path, 0, -3) : ($page->path === '' ? '' : '/'.$page->path)))
@foreach (array_filter([$deLoc, ($isTwin || ! $pages->contains('path', $page->path.'-en')) ? $enLoc : null]) as $loc)
<url><loc>{{ $loc }}</loc>@if ($lastmod = $page->path === '' ? \Illuminate\Support\Carbon::parse(\App\Models\Product::confirmed()->max('updated_at')) : $page->lastmod)<lastmod>{{ $lastmod->toDateString() }}</lastmod>@endif @if ($img)<image:image><image:loc>{{ str_starts_with($img, 'http') && ! str_starts_with($img, url('/')) ? $img : $site.'/'.ltrim(parse_url($img, PHP_URL_PATH), '/') }}</image:loc><image:title>{{ $page->pageable->fullName() }}</image:title></image:image>@endif</url>
@endforeach
@endforeach
@foreach (\App\Http\Controllers\VersusController::indexablePairs() as $pair)
<url><loc>{{ $site }}/vergleich/{{ $pair }}</loc></url>
<url><loc>{{ $site }}/en/vergleich/{{ $pair }}</loc></url>
@endforeach
@foreach (array_merge(['kategorien'], array_map(fn ($k) => 'kategorien/'.$k, array_keys(\App\Support\CategoryPages::counts())), ['finder', 'suche', 'kostenrechner', 'wasserqualitaet'],
    \App\Models\Installer::published()->where('sample', false)->exists() ? ['professionals'] : []) as $tool)
<url><loc>{{ $site }}/{{ $tool }}</loc></url>
<url><loc>{{ $site }}/en/{{ $tool }}</loc></url>
@endforeach
@foreach (array_keys(\App\Support\CommunityTopics::index()['topics']) as $topic)
<url><loc>{{ $site }}/community/{{ $topic }}</loc></url>
<url><loc>{{ $site }}/en/community/{{ $topic }}</loc></url>
@endforeach
@foreach (\App\Models\CommunityQuestion::approved()->whereHas('publicAnswers')->get() as $question)
<url><loc>{{ $site }}{{ $question->locale === 'en' ? '/en' : '' }}{{ $question->path() }}</loc><lastmod>{{ $question->updated_at->toDateString() }}</lastmod></url>
@endforeach
@foreach (array_merge(['schadstoffe'], array_map(fn ($k) => 'schadstoffe/'.$k, array_keys(\App\Support\Contaminants::all()))) as $path)
<url><loc>{{ $site }}/{{ $path }}</loc><lastmod>{{ \App\Support\Contaminants::CHECKED }}</lastmod></url>
<url><loc>{{ $site }}/en/{{ $path }}</loc><lastmod>{{ \App\Support\Contaminants::CHECKED }}</lastmod></url>
@endforeach
@foreach (\App\Http\Controllers\FilterController::sitemapPaths() as $path)
<url><loc>{{ $site }}/{{ $path }}</loc></url>
<url><loc>{{ $site }}/en/{{ $path }}</loc></url>
@endforeach
@foreach (\App\Models\Installer::published()->where('sample', false)->get() as $installer)
<url><loc>{{ $site }}/professionals/{{ $installer->slug }}</loc><lastmod>{{ $installer->updated_at->toDateString() }}</lastmod></url>
@endforeach
@foreach ($brands ?? [] as $brand)
<url><loc>{{ $site }}/brands/{{ $brand->slug }}</loc></url>
<url><loc>{{ $site }}/en/brands/{{ $brand->slug }}</loc></url>
@endforeach
@foreach ($extra as $product)
<url><loc>{{ $site }}/products/{{ $product->slug }}</loc><lastmod>{{ $product->updated_at->toDateString() }}</lastmod></url>
<url><loc>{{ $site }}/en/products/{{ $product->slug }}</loc><lastmod>{{ $product->updated_at->toDateString() }}</lastmod></url>
@endforeach
</urlset>
