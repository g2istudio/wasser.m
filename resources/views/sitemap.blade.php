{!! '<'.'?xml version="1.0" encoding="UTF-8"?>' !!}
<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9" xmlns:image="http://www.google.com/schemas/sitemap-image/1.1">
@foreach ($pages as $page)
@php($img = $page->pageable instanceof \App\Models\Product ? $page->pageable->imageUrl() : null)
<url><loc>{{ $site }}/{{ $page->path }}</loc>@if ($page->lastmod)<lastmod>{{ $page->lastmod->toDateString() }}</lastmod>@endif @if ($img)<image:image><image:loc>{{ str_starts_with($img, 'http') && ! str_starts_with($img, url('/')) ? $img : $site.'/'.ltrim(parse_url($img, PHP_URL_PATH), '/') }}</image:loc><image:title>{{ $page->pageable->fullName() }}</image:title></image:image>@endif</url>
@endforeach
<url><loc>{{ $site }}/finder</loc></url>
<url><loc>{{ $site }}/suche</loc></url>
<url><loc>{{ $site }}/kostenrechner</loc></url>
<url><loc>{{ $site }}/wasserqualitaet</loc></url>
<url><loc>{{ $site }}/professionals</loc></url>
@foreach (\App\Models\Installer::published()->where('sample', false)->get() as $installer)
<url><loc>{{ $site }}/professionals/{{ $installer->slug }}</loc><lastmod>{{ $installer->updated_at->toDateString() }}</lastmod></url>
@endforeach
@foreach ($extra as $product)
<url><loc>{{ $site }}/products/{{ $product->slug }}</loc><lastmod>{{ $product->updated_at->toDateString() }}</lastmod></url>
@endforeach
</urlset>
