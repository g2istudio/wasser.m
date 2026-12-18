<?php

namespace App\Support;

/**
 * Splits a legacy static HTML page into the parts the Laravel layout needs,
 * keeping the original markup byte-for-byte (no DOM re-serialisation) and
 * turning relative URLs into root-relative ones, so the content renders the
 * same at its extensionless URL.
 */
class LegacyPageParser
{
    /** Scripts that the shared layout always loads. */
    private const LAYOUT_SCRIPTS = ['assets/i18n.js', 'assets/app.js'];

    public function parse(string $html, string $relativeFile): array
    {
        $dir = trim(str_replace('\\', '/', dirname($relativeFile)), '.');
        $html = $this->absolutizeUrls($html, $dir);

        $result = [
            'locale' => preg_match('/<html[^>]*\blang="(\w\w)/i', $html, $m) ? strtolower($m[1]) : 'de',
            'title' => $this->match('#<title>(.*?)</title>#si', $html, decode: true),
            'description' => $this->match('#<meta\s+name="description"\s+content="([^"]*)"#i', $html, decode: true),
            'redirect_to' => null,
            'raw_html' => null,
        ];

        if (preg_match('#<meta\s+http-equiv="refresh"\s+content="\d+;\s*url=([^"]+)"#i', $html, $m)) {
            $result['redirect_to'] = '/'.ltrim(preg_replace('/\.html$/', '', $m[1]), '/');

            return $result;
        }

        $head = $this->match('#<head[^>]*>(.*?)</head>#si', $html) ?? '';
        $body = $this->match('#<body[^>]*>(.*)</body>#si', $html) ?? '';
        $result['body_attrs'] = trim($this->match('#<body([^>]*)>#i', $html) ?? '');

        if (! preg_match('#<header\b#i', $body)) {
            $result['raw_html'] = $html;

            return $result;
        }

        $result['stylesheets'] = [];
        if (preg_match_all('#<link\s+rel="stylesheet"\s+href="([^"]+)"[^>]*>#i', $head, $mm)) {
            foreach ($mm[1] as $href) {
                $result['stylesheets'][] = preg_replace('/\?.*$/', '', $href);
            }
        }
        $result['head_html'] = trim($this->cleanHead($head));

        $result['topbar_tagline'] = preg_match('#<div class="topbar">.*?<span>.*?</span>\s*<span>(.*?)</span>#si', $body, $m)
            ? trim(html_entity_decode($m[1], ENT_QUOTES | ENT_HTML5)) : null;

        $afterHeader = preg_split('#</header>#i', $body, 2)[1] ?? '';
        $parts = preg_split('#<footer\b.*?</footer>#si', $afterHeader, 2);
        $result['main_html'] = trim($parts[0]);
        $result['tail_html'] = trim($this->stripLayoutScripts($parts[1] ?? ''));

        return $result;
    }

    private function cleanHead(string $head): string
    {
        $patterns = [
            '#<!--\s*Google tag.*?-->#si',
            '#<script[^>]*googletagmanager\.com[^>]*>\s*</script>#si',
            '#<script>\s*window\.dataLayer.*?</script>#si',
            '#<meta\s+charset[^>]*>#i',
            '#<meta\s+[^>]*name="viewport"[^>]*>#i',
            '#<title>.*?</title>#si',
            '#<meta\s+name="description"[^>]*>#i',
            '#<link\s+rel="stylesheet"[^>]*>#i',
            '#<link\s+[^>]*rel="(icon|apple-touch-icon|manifest|shortcut icon)"[^>]*>#i',
            '#<meta\s+name="theme-color"[^>]*>#i',
        ];
        $head = preg_replace($patterns, '', $head);

        return preg_replace("/\n\s*\n+/", "\n", $head);
    }

    private function stripLayoutScripts(string $tail): string
    {
        return preg_replace_callback('#<script\b[^>]*\bsrc="/?([^"?]+)[^"]*"[^>]*>\s*</script>#i', function ($m) {
            return in_array($m[1], self::LAYOUT_SCRIPTS, true) ? '' : $m[0];
        }, $tail);
    }

    public function absolutizeUrls(string $html, string $dir): string
    {
        $resolve = function (string $url) use ($dir): string {
            $url = trim($url);
            if ($url === '' || preg_match('#^([a-z][a-z0-9+.-]*:|//|/|\#|\$\{|\{)#i', $url)) {
                return $url;
            }
            $suffix = '';
            if (preg_match('/^([^?#]*)([?#].*)$/', $url, $m)) {
                [$url, $suffix] = [$m[1], $m[2]];
            }
            $segments = $dir === '' ? [] : explode('/', $dir);
            foreach (explode('/', $url) as $seg) {
                if ($seg === '..') {
                    array_pop($segments);
                } elseif ($seg !== '.' && $seg !== '') {
                    $segments[] = $seg;
                }
            }
            $path = '/'.implode('/', $segments);
            if (preg_match('/\.html$/', $path)) {
                $path = preg_replace('/(^|\/)index\.html$/', '$1', $path);
                $path = preg_replace('/\.html$/', '', $path);
            }

            return $path.$suffix;
        };

        $html = preg_replace_callback('#\b(href|src|action|poster|data-src)=(["\'])(.*?)\2#is', function ($m) use ($resolve) {
            return $m[1].'='.$m[2].$resolve($m[3]).$m[2];
        }, $html);

        return preg_replace_callback('#\bsrcset=(["\'])(.*?)\1#is', function ($m) use ($resolve) {
            $items = array_map(function ($item) use ($resolve) {
                $bits = preg_split('/\s+/', trim($item), 2);

                return trim($resolve($bits[0]).' '.($bits[1] ?? ''));
            }, explode(',', $m[2]));

            return 'srcset='.$m[1].implode(', ', $items).$m[1];
        }, $html);
    }

    private function match(string $re, string $s, bool $decode = false): ?string
    {
        if (! preg_match($re, $s, $m)) {
            return null;
        }

        return $decode ? trim(html_entity_decode($m[1], ENT_QUOTES | ENT_HTML5)) : $m[1];
    }
}
