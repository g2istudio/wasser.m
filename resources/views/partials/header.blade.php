<header class="site-header">
<div class="header-shell container">
<a aria-label="WASSER.MARKET Startseite" class="site-brand" href="/">
<img alt="WASSER.MARKET – Datenbank für Wassertechnologie" src="/assets/img/wasser-market-logo.jpg" loading="eager" decoding="async">
</a>
<nav aria-label="Hauptnavigation" class="desktop-nav">
<a data-de="Produkte" data-en="Products" href="/products">Produkte</a>
<a data-de="Kategorien" data-en="Categories" href="/kategorien">Kategorien</a>
<a data-de="Marken" data-en="Brands" href="/brands">Marken</a>
<a data-de="Ersatzfilter" data-en="Filters" href="/ersatzfilter">Ersatzfilter</a>
<a data-de="Vergleichen" data-en="Compare" href="/compare">Vergleichen</a>
<a data-de="Anlage finden" data-en="Find a system" href="/finder">Anlage finden</a>
<a href="/community">Community</a>
<div class="nav-more">
<button aria-expanded="false" class="nav-more-btn" data-de="Wissen" data-en="Knowledge" type="button">Wissen</button>
<div class="nav-more-menu">
<a data-de="Wasserwissen" data-en="Water Knowledge" href="/knowledge">Wasserwissen</a>
<a data-de="Schadstoffe von A bis Z" data-en="Contaminants A to Z" href="/schadstoffe">Schadstoffe von A bis Z</a>
<a data-de="Technologien" data-en="Technologies" href="/technologies">Technologien</a>
<a data-de="Ratgeber" data-en="Guides" href="/articles/reverse-osmosis">Ratgeber</a>
<a data-de="Wasserqualität &amp; Härte" data-en="Water quality &amp; hardness" href="/wasserqualitaet">Wasserqualität &amp; Härte</a>
<a data-de="Kostenrechner" data-en="Cost calculator" href="/kostenrechner">Kostenrechner</a>
<a data-de="Fachbetriebe" data-en="Installers" href="/professionals">Fachbetriebe</a>
</div>
</div>
</nav>
<div class="header-tools">
<a aria-label="Suche" class="icon-btn header-search-link" href="/suche">⌕</a>
@php($dePath = preg_replace('#^/en(?=/|$)#', '', request()->getPathInfo()) ?: '/')
@php($qs = request()->getQueryString() ? '?'.request()->getQueryString() : '')
<div aria-label="Language switcher" class="lang-switch compact"><a data-lang="de" hreflang="de" href="{{ $dePath.$qs }}">DE</a><a data-lang="en" hreflang="en" href="{{ \App\Support\HtmlLocalizer::enPath($dePath).$qs }}">EN</a></div>
<a aria-label="{{ app()->getLocale() === 'en' ? 'Compare' : 'Vergleichen' }}" class="btn primary compact-compare" href="/compare">⇄ <span data-de="Vergleichen" data-en="Compare">Vergleichen</span></a>
<button aria-expanded="false" aria-label="Menü öffnen" class="icon-btn mobile-menu-btn" type="button">☰</button>
</div>
</div>
<div aria-hidden="true" class="mobile-nav-panel">
<div class="container mobile-nav-inner">
<a href="/products">Produkte</a><a href="/kategorien" data-de="Kategorien" data-en="Categories">Kategorien</a><a href="/brands">Marken</a><a href="/ersatzfilter" data-de="Ersatzfilter" data-en="Replacement filters">Ersatzfilter</a><a href="/compare">Vergleichen</a><a href="/finder">Anlage finden</a><a href="/kostenrechner">Kostenrechner</a><a href="/wasserqualitaet">Wasserqualität</a><a href="/community">Community</a><a href="/knowledge">Wasserwissen</a><a href="/schadstoffe" data-de="Schadstoffe" data-en="Contaminants">Schadstoffe</a><a href="/technologies">Technologien</a>
</div>
</div>
</header>
