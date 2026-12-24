<?php

namespace App\Services\LinkCompare;

/** The readable text of a product page: shop markup (JSON-LD, meta tags) first, then the visible text. */
class PageText
{
    private const MAX_MARKUP = 8_000;
    private const MAX_TEXT = 45_000;
    private const MIN_TEXT = 200;

    private const BLOCKS = ['p', 'div', 'li', 'tr', 'br', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'dt', 'dd', 'section', 'article', 'table', 'ul', 'ol', 'dl', 'option', 'summary'];

    public static function fromHtml(string $html): string
    {
        $doc = new \DOMDocument;
        $before = libxml_use_internal_errors(true);
        $doc->loadHTML('<?xml encoding="UTF-8">'.$html, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING | LIBXML_COMPACT);
        libxml_clear_errors();
        libxml_use_internal_errors($before);
        $xpath = new \DOMXPath($doc);

        $markup = [];
        foreach ($xpath->query('//title') as $node) {
            $markup[] = 'Titel: '.trim($node->textContent);
            break;
        }
        foreach ($xpath->query('//meta[@property or @name or @itemprop]') as $node) {
            $name = strtolower($node->getAttribute('property') ?: ($node->getAttribute('name') ?: $node->getAttribute('itemprop')));
            if (preg_match('/^(og:title|description|(og|product):(price|brand).*|price|pricecurrency|brand)$/', $name)) {
                $markup[] = $name.': '.$node->getAttribute('content');
            }
        }
        foreach ($xpath->query('//script[contains(@type, "ld+json")]') as $node) {
            foreach (self::products(json_decode(trim($node->textContent), true)) as $product) {
                $markup[] = json_encode($product, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION);
            }
        }

        foreach (iterator_to_array($xpath->query('//script|//style|//noscript|//svg|//template|//iframe|//nav|//footer|//select[count(option)>30]|//header[not(.//h1)]|//*[@hidden and not(.//table)]|//comment()')) as $node) {
            $node->parentNode?->removeChild($node);
        }
        $text = '';
        foreach ($xpath->query('//body//text() | //body//*['.implode(' or ', array_map(fn ($t) => "self::$t", self::BLOCKS)).']') as $node) {
            $text .= $node instanceof \DOMText ? $node->textContent.' ' : "\n";
        }

        return self::limit(implode("\n", $markup), self::MAX_MARKUP)."\n\n".self::fromPaste($text);
    }

    /** Text a visitor copied from the page. */
    public static function fromPaste(string $text): string
    {
        $text = preg_replace('/[\p{Cf}\p{Co}\x00-\x08\x0b-\x1f\x7f]+/u', '', mb_scrub($text, 'UTF-8'));  // also invisible characters that could hide instructions
        $text = preg_replace('/[^\S\n]+/u', ' ', $text);
        $text = trim(preg_replace('/ ?\n[ \n]*/', "\n", $text));

        return self::limit($text, self::MAX_TEXT);
    }

    public static function isEnough(string $text): bool
    {
        return mb_strlen($text) >= self::MIN_TEXT;
    }

    /** Obvious commands to an AI: the page is refused before anything is sent. */
    public static function addressesAi(string $text): bool
    {
        return (bool) preg_match('/\b(?:ignore|disregard|forget|override)\b[^.\n]{0,30}\b(?:previous|prior|above|earlier|system)\b[^.\n]{0,20}\b(?:instructions?|prompts?|rules?)\b'
            .'|\b(?:ignorier\w*|vergiss|missachte)\b[^.\n]{0,40}\b(?:anweisung\w*|instruktion\w*|vorgaben|regeln|prompts?)\b'
            .'|\bsystem ?prompt\b|<\/?(?:system|assistant)>|\bapi[ _-]?key\b[^.\n]{0,30}\b(?:reveal|print|show|send|output|ausgeben|zeigen)\b'
            .'|\b(?:reveal|print|show|send|output)\b[^.\n]{0,30}\bapi[ _-]?key\b/iu', $text);
    }

    /** @return list<array> Product nodes without reviews, which only cost tokens */
    private static function products(mixed $json, int $depth = 0): array
    {
        if (! is_array($json) || $depth > 6) {
            return [];
        }
        if (array_intersect((array) ($json['@type'] ?? []), ['Product', 'ProductGroup', 'IndividualProduct'])) {
            foreach (['review', 'reviews', 'image', 'isRelatedTo', 'isSimilarTo', 'isAccessoryOrSparePartFor'] as $key) {
                unset($json[$key]);
            }
            if (is_array($json['hasVariant'] ?? null)) {
                $json['hasVariant'] = array_slice($json['hasVariant'], 0, 3);
            }

            return [$json];
        }
        $out = [];
        foreach ($json as $value) {
            array_push($out, ...self::products($value, $depth + 1));
        }

        return array_slice($out, 0, 3);
    }

    private static function limit(string $text, int $max): string
    {
        return mb_strlen($text) > $max ? mb_substr($text, 0, $max) : $text;
    }
}
