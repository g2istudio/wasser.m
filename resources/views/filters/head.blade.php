{{-- Head of the filter pages: $path (German, without domain), $title, $description, $index, $crumbs [[name, path], ...], optional $ld and $image. --}}
@php
    $site = config('wasser.site_url');
    $isEn = app()->getLocale() === 'en';
    $prefix = $site.($isEn ? '/en' : '');
    $json = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG;
    $list = ['@context' => 'https://schema.org', '@type' => 'BreadcrumbList', 'itemListElement' => collect($crumbs)->map(fn ($c, $i) => [
        '@type' => 'ListItem', 'position' => $i + 1, 'name' => $c[0], 'item' => $c[1] === '/' ? $prefix.($isEn ? '' : '/') : $prefix.$c[1]])->all()];
@endphp
<link rel="canonical" href="{{ $site.$path }}">
<meta name="robots" content="{{ $index ? 'index,follow,max-image-preview:large,max-snippet:-1' : 'noindex,follow' }}">
@if ($isEn)
<meta name="wm-title-en" content="{{ $title }}">
<meta name="wm-description-en" content="{{ $description }}">
@endif
<meta property="og:title" content="{{ $title }}">
<meta property="og:description" content="{{ $description }}">
<meta property="og:type" content="website">
<meta property="og:url" content="{{ $prefix.$path }}">
<meta property="og:site_name" content="WASSER.MARKET">
@if (! empty($image))
<meta property="og:image" content="{{ $image }}">
@endif
@if (! empty($ld))
<script type="application/ld+json">{!! json_encode($ld, $json) !!}</script>
@endif
<script type="application/ld+json">{!! json_encode($list, $json) !!}</script>
