{{-- $path, $title, $description, $ld (JSON-LD objects), $crumbs ([name, path]), $indexable --}}
@php
    $isEn = app()->getLocale() === 'en';
    $prefix = config('wasser.site_url').($isEn ? '/en' : '');
    $list = [['@type' => 'ListItem', 'position' => 1, 'name' => $isEn ? 'Home' : 'Startseite', 'item' => $prefix.($isEn ? '' : '/')]];
    foreach ($crumbs as $i => [$name, $to]) {
        $list[] = ['@type' => 'ListItem', 'position' => $i + 2, 'name' => $name, 'item' => $prefix.$to];
    }
@endphp
<link rel="canonical" href="{{ config('wasser.site_url').$path }}">
<meta name="robots" content="{{ $indexable ? 'index,follow,max-image-preview:large,max-snippet:-1' : 'noindex,follow' }}">
@if ($isEn)
<meta name="wm-title-en" content="{{ $title }}">
<meta name="wm-description-en" content="{{ $description }}">
@endif
<meta property="og:title" content="{{ $title }}">
<meta property="og:description" content="{{ $description }}">
<meta property="og:type" content="website">
<meta property="og:url" content="{{ $prefix.$path }}">
<meta property="og:site_name" content="WASSER.MARKET">
<meta property="og:locale" content="{{ $isEn ? 'en_US' : 'de_DE' }}">
<meta property="og:image" content="{{ config('wasser.site_url') }}/assets/img/wasser-market-logo.jpg">
@foreach ([...$ld, ['@context' => 'https://schema.org', '@type' => 'BreadcrumbList', 'itemListElement' => $list]] as $data)
<script type="application/ld+json">{!! json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) !!}</script>
@endforeach
<link rel="stylesheet" href="/assets/css/community.css?v={{ config('wasser.asset_version') }}">
