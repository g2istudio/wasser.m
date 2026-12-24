<?php

namespace App\Support;

/**
 * Server-side version of the language switch of assets/i18n.js.
 *
 * Legacy pages are written in English and were translated to German in the
 * browser (dictionary in i18n.js); new templates carry data-de / data-en.
 * Rendering the language on the server lets search engines index the German
 * pages in German and the English version under /en/.
 */
class HtmlLocalizer
{
    /** Paths that stay language-neutral (never prefixed with /en). */
    private const NEUTRAL = '#^/(?:assets|data|storage|api|admin|brand-portal|livewire|en(?:/|$)|sitemap\.xml|favicon|up$|preisalarm/)#';

    private static ?array $dict = null;

    /** English => German dictionary from assets/i18n.js. */
    public static function dictionary(): array
    {
        if (self::$dict !== null) {
            return self::$dict;
        }
        $js = @file_get_contents(public_path('assets/i18n.js')) ?: '';
        if (preg_match('/const WASSER_TRANSLATIONS=(\{.*?\});\s*\n/s', $js, $m)) {
            self::$dict = json_decode($m[1], true) ?: [];
        }

        return self::$dict ??= [];
    }

    public static function localize(string $html, string $locale, string $path): string
    {
        // Keep scripts, styles and textareas untouched.
        $vault = [];
        $html = preg_replace_callback('#<(script|style|textarea)\b.*?</\1>#is', function ($m) use (&$vault) {
            $vault[] = $m[0];

            return "\x00".(count($vault) - 1)."\x00";
        }, $html);

        // English article twins ("/articles/x-en") live at "/en/articles/x".
        $html = preg_replace('#\bhref="(?:\.\./|/)?articles/([a-z0-9-]+)-en"#', 'href="/en/articles/$1"', $html);

        $attr = $locale === 'en' ? 'data-en' : 'data-de';
        // Text-only elements with data-de / data-en.
        $html = preg_replace_callback('#(<([a-zA-Z][a-zA-Z0-9]*)\b[^>]*?\s'.$attr.'="([^"]*)"[^>]*>)([^<]*)(</\2>)#', fn ($m) => $m[1].$m[3].$m[5], $html);

        if ($locale === 'de') {
            $dict = self::dictionary();
            $html = preg_replace_callback('#>([^<>\x00]+)<#', function ($m) use ($dict) {
                $raw = $m[1];
                $t = trim(html_entity_decode($raw, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
                if ($t === '' || ! isset($dict[$t])) {
                    return $m[0];
                }
                preg_match('/^\s*/', $raw, $lead);
                preg_match('/\s*$/', $raw, $trail);

                return '>'.$lead[0].e($dict[$t]).$trail[0].'<';
            }, $html);
        } else {
            // German-only text (e.g. agent-imported pages): reverse dictionary.
            $reverse = array_flip(self::dictionary());
            $html = preg_replace_callback('#>([^<>\x00]+)<#', function ($m) use ($reverse) {
                $raw = $m[1];
                $t = trim(html_entity_decode($raw, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
                if ($t === '' || ! isset($reverse[$t])) {
                    return $m[0];
                }
                preg_match('/^\s*/', $raw, $lead);
                preg_match('/\s*$/', $raw, $trail);

                return '>'.$lead[0].e($reverse[$t]).$trail[0].'<';
            }, $html);
            $html = self::englishHead($html, $path);
            $html = preg_replace_callback('#\b(href|action)="([^"]*)"#', function ($m) use ($path) {
                $url = self::absolute($m[2], $path);
                if ($url === null || preg_match(self::NEUTRAL, $url)) {
                    return $m[0];
                }

                return $m[1].'="'.self::enPath($url).'"';
            }, $html);
        }

        // English head texts for englishHead(), never shown to visitors
        $html = preg_replace('#<meta name="wm-(?:title|description)-en" content="[^"]*">\s*#', '', $html);
        $html = self::alternates($html, $path, $locale);
        $html = preg_replace('#<html\b[^>]*>#', '<html lang="'.$locale.'">', $html, 1);
        $html = preg_match('#<body\b[^>]*data-page-lang=#', $html)
            ? preg_replace('#(<body\b[^>]*data-page-lang=")[a-z]+"#', '${1}'.$locale.'"', $html, 1)
            : preg_replace('#<body\b#', '<body data-page-lang="'.$locale.'"', $html, 1);

        return preg_replace_callback("#\x00(\d+)\x00#", fn ($m) => $vault[(int) $m[1]], $html);
    }

    /** /en URL of a German path ("/" -> "/en"). */
    public static function enPath(string $path): string
    {
        $path = '/'.ltrim($path, '/');

        return $path === '/' ? '/en' : '/en'.$path;
    }

    /** Resolve a link of the German page to a site-absolute path, or null if external. */
    private static function absolute(string $href, string $path): ?string
    {
        if ($href === '' || preg_match('#^(?:[a-z][a-z0-9+.-]*:|//|\#|\?)#i', $href)) {
            return null;
        }
        if ($href[0] === '/') {
            return $href;
        }
        $dir = preg_replace('#/[^/]*$#', '/', $path === '' ? '/' : $path);
        $parts = [];
        foreach (explode('/', $dir.$href) as $seg) {
            if ($seg === '..') {
                array_pop($parts);
            } elseif ($seg !== '.' && $seg !== '') {
                $parts[] = $seg;
            }
        }
        $out = '/'.implode('/', $parts);

        return str_ends_with($href, '/') && $out !== '/' ? $out.'/' : $out;
    }

    private static function alternates(string $html, string $path, string $locale): string
    {
        $site = config('wasser.site_url');
        $de = $site.($path === '/' ? '/' : $path);
        $en = $site.self::enPath($path);
        $links = '<link rel="alternate" hreflang="de" href="'.e($de).'">'
            .'<link rel="alternate" hreflang="en" href="'.e($en).'">'
            .'<link rel="alternate" hreflang="x-default" href="'.e($de).'">';
        $html = preg_replace('#<link rel="alternate" hreflang="[^"]*" href="[^"]*">\s*#', '', $html);
        if ($locale === 'en') {
            $html = preg_replace('#(<link rel="canonical" href=")[^"]*(")#', '${1}'.e($en).'${2}', $html);
            $html = preg_replace('#(<meta property="og:url" content=")[^"]*(")#', '${1}'.e($en).'${2}', $html);
        }

        return preg_replace('#</head>#', $links."\n</head>", $html, 1);
    }

    /** English title and description from the (English) page content. */
    private static function englishHead(string $html, string $path): string
    {
        $h1 = preg_match('#<h1\b[^>]*>(.*?)</h1>#s', $html, $m) ? trim(preg_replace('/\s+/', ' ', strip_tags($m[1]))) : null;
        $lead = preg_match('#<p class="lead"[^>]*>(.*?)</p>#s', $html, $m) ? trim(preg_replace('/\s+/', ' ', strip_tags($m[1]))) : null;
        // texts written for the head win over the ones derived from the page
        $given = fn (string $name) => preg_match('#<meta name="wm-'.$name.'-en" content="([^"]+)">#', $html, $m) ? html_entity_decode($m[1], ENT_QUOTES | ENT_HTML5) : null;
        $lead = $given('description') ?? $lead;
        if ($full = $given('title')) {
            $html = preg_replace_callback('#<title>.*?</title>#s', fn () => '<title>'.e($full).'</title>', $html, 1);
            $html = preg_replace_callback('#(<meta property="og:title" content=")[^"]*(")#', fn ($m) => $m[1].e($full).$m[2], $html);
        } elseif ($h1) {
            $title = e(html_entity_decode($h1, ENT_QUOTES | ENT_HTML5).' | WASSER.MARKET');
            $html = preg_replace('#<title>.*?</title>#s', '<title>'.$title.'</title>', $html, 1);
            $html = preg_replace('#(<meta property="og:title" content=")[^"]*(")#', '${1}'.$title.'${2}', $html);
        }
        if ($lead) {
            $desc = str_replace(['\\', '$'], ['\\\\', '\\$'], e(mb_strimwidth(html_entity_decode($lead, ENT_QUOTES | ENT_HTML5), 0, 158, '…')));
            $html = preg_replace('#(<meta name="description" content=")[^"]*(")#', '${1}'.$desc.'${2}', $html);
            $html = preg_replace('#(<meta property="og:description" content=")[^"]*(")#', '${1}'.$desc.'${2}', $html);
        }

        return preg_replace('#<meta property="og:locale" content="[^"]*">#', '<meta property="og:locale" content="en_GB">', $html);
    }
}
