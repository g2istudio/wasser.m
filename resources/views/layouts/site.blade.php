@php($v = config('wasser.asset_version'))
<!DOCTYPE html>
<html lang="{{ $locale ?? 'de' }}">
<head>
@if ($gtag = config('wasser.gtag_id'))
<!-- Google tag (gtag.js) -->
<script async src="https://www.googletagmanager.com/gtag/js?id={{ $gtag }}"></script>
<script>
  window.dataLayer = window.dataLayer || [];
  function gtag(){dataLayer.push(arguments);}
  gtag('js', new Date());
  gtag('config', '{{ $gtag }}');
</script>
@endif
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>{{ $title }}</title>
@if (! empty($description))
<meta name="description" content="{{ $description }}">
@endif
@foreach ($stylesheets ?? ['/assets/css/core.css', '/assets/css/product.css'] as $css)
<link rel="stylesheet" href="{{ $css }}?v={{ $v }}">
@endforeach
<link rel="stylesheet" href="/assets/css/enhancements.css?v={{ $v }}">
<link href="/assets/favicon/favicon.ico" rel="icon" sizes="any">
<link href="/assets/favicon/favicon.svg" rel="icon" type="image/svg+xml">
<link href="/assets/favicon/favicon-32x32.png" rel="icon" sizes="32x32" type="image/png">
<link href="/assets/favicon/favicon-16x16.png" rel="icon" sizes="16x16" type="image/png">
<link href="/assets/favicon/apple-touch-icon.png" rel="apple-touch-icon" sizes="180x180">
<link href="/assets/favicon/site.webmanifest" rel="manifest">
<meta content="#ffffff" name="theme-color">
{!! $headHtml ?? '' !!}
@stack('head')
<script>
// a product photo the shop does not let us show (403 by Referer) or that is gone: neutral "Foto folgt" picture
document.addEventListener('error',function(e){var t=e.target;if(t&&t.tagName==='IMG'&&!t.dataset.fallback&&t.closest('.product-card,.device-photo,.compare-thumb,.autocomplete-item,table,#finder')){t.dataset.fallback='1';t.src='/assets/img/photo-coming.svg';}},true);
</script>
</head>
<body {!! $bodyAttrs ?? 'class="wm-v2"' !!}>
@include('partials.topbar', ['tagline' => $topbarTagline ?? null])
@include('partials.header')
{!! $mainHtml ?? '' !!}
@yield('main')
@include('partials.footer')
<script defer src="/data/catalog.js?v={{ $v }}-{{ \App\Support\CatalogVersion::get() }}"></script>
<script defer src="/assets/i18n.js?v={{ $v }}"></script>
<script defer src="/assets/app.js?v={{ $v }}"></script>
{!! $tailHtml ?? '' !!}
@stack('scripts')
</body>
</html>
