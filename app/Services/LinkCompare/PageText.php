<?php

namespace App\Services\LinkCompare;

/**
 * The readable text of a product page: shop markup (JSON-LD, meta tags) first, then the visible text. Every character
 * sent to Claude is paid for, so menus, reviews, other products, repeated lines and shop talk stay out.
 */
class PageText
{
    private const MAX_MARKUP = 8_000;
    private const MAX_PASTE = 45_000;

    /** Up to here every line is kept, after that only lines that can hold data, up to the maximum. */
    private const FULL_TEXT = 9_000;
    private const MAX_TEXT = 18_000;

    /** class or id words of blocks that are not about this product */
    private const NOISE = '/(?:^|[\s_-])(?:related|recommend\w*|upsells?|cross-?sell\w*|similar|reviews?|testimonials?|bewertung(?:en)?|kundenstimmen|avis|cookies?|consent|newsletter'
        .'|breadcrumbs?|mini-?cart|(?:cart|menu|nav|search)-drawer|fkcart\w*|menu|navigation|login|payment-icons|recently-viewed|cookie\w*)(?:$|[\s_-])/i';

    /** lines worth keeping on a long page */
    private const DATA = '/\d|osmos|filter|membran|filtr|install|garanti|warrant|tank|remov|reduz|reduc|entfern|elimin|zertifi|certif|geprüft|lieferumfang|enthalten|includ|contenu|material|matériau|kunststoff|edelstahl|auftisch|untertisch|countertop|tabletop|under.?sink|monat|month|mois|wechsel/iu';
    private const PRICE = '/(?:€|\$|£|\b(?:EUR|CHF|USD)\b)\s?\d|\d\s?(?:€|\$|£|,-|(?:EUR|CHF|USD)\b)/u';

    /** program code some shops leave in the visible text */
    private const CODE = '/[{}]\s*$|^\s*[}\])]+[;,)]*$|=>|function\s*\(|\$\(|\{"|(?:=|\w\(|\breturn\b).*;\s*$/';
    /** how long filters last and what is certified: worth more than the rest of the prose */
    private const CARE = '/(?:filter|membran|filtre|cartridge|kartusche).{0,120}(?:monat|month|mois|\bjahr|\byear)|(?:monat|month|mois|\bjahr|\byear).{0,120}(?:filter|membran|filtre|cartridge|kartusche)|NSF|ANSI|LFGB|KTW|DVGW|TÜV|lieferumfang/iu';
    private const LITTLE_TEXT = 1_500;
    private const MIN_TEXT = 200;

    private const BLOCKS = ['p', 'div', 'li', 'tr', 'br', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'dt', 'dd', 'section', 'article', 'table', 'ul', 'ol', 'dl', 'option', 'summary'];

    /** @param bool $whole the visible text untrimmed, for a page whose trimmed text did not say enough */
    public static function fromHtml(string $html, bool $whole = false): string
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
        $body = $doc->getElementsByTagName('body')->item(0);
        $full = $body ? self::tidy(self::visible($body)) : '';
        $name = self::tidy($xpath->query('//h1')->item(0)?->textContent ?? '');
        $total = max(1, strlen($doc->textContent));
        $filterCard = null;
        foreach (iterator_to_array($xpath->query('//body//*[@class or @id]')) as $node) {
            $names = $node->getAttribute('class').' '.$node->getAttribute('id');
            $size = strlen($node->textContent);
            // never the block with the product itself, a data table or most of the page
            if (! $node->parentNode || ! preg_match(self::NOISE, $names) || preg_match('/description|beschreibung/i', $names) && ! preg_match('/recommend/i', $names)
                || $size >= $total / 2 || $xpath->query('.//h1|.//table|self::table|ancestor-or-self::h1', $node)->length > 0) {
                continue;
            }
            if ($filterCard && str_starts_with($node->getNodePath(), $filterCard.'/')) {
                continue;
            }
            // small card that says how long the replacement filter of this device lasts
            if ($size < 3000 && preg_match('/\d+ ?(?:monate|months|mois)\b/iu', $node->textContent) && preg_match('/filter|filtre/iu', $node->textContent)) {
                $filterCard = $node->getNodePath();
                continue;
            }
            $node->parentNode->removeChild($node);
        }
        $markup = self::limit(implode("\n", $markup), self::MAX_MARKUP);
        $text = self::condense($body ? self::tidy(self::visible($body)) : '');

        return $markup."\n\n".($whole || self::lostTooMuch($full, $text, $markup, $name) ? self::limit($full, self::MAX_PASTE) : $text);
    }

    /** Safety net: name or price fell out, or hardly anything is left. Then the whole text is sent. */
    private static function lostTooMuch(string $full, string $text, string $markup, string $name): bool
    {
        $flat = fn (string $value) => preg_replace('/\s+/u', '', $value);

        return (mb_strlen($text) < self::LITTLE_TEXT && mb_strlen($full) > 2 * mb_strlen($text))
            || ($name !== '' && ! str_contains($flat($text), $flat($name)))
            || (preg_match(self::PRICE, $full) && ! preg_match(self::PRICE, $text) && ! preg_match('/price"?:\s*"?\d|price:amount: ?\d/i', $markup));
    }

    /** Text with a line break around every block. */
    private static function visible(\DOMNode $node): string
    {
        $out = '';
        foreach ($node->childNodes as $child) {
            $out .= $child instanceof \DOMText ? $child->textContent.' ' : self::visible($child);
        }

        if ($node->nodeName === 'tr') {
            $out = preg_replace('/\s+/u', ' ', $out);  // label and values of a table row belong together
        }

        return in_array($node->nodeName, self::BLOCKS, true) ? "\n".$out."\n" : $out;
    }

    /** Without repetitions; from the far end of a long page only lines with data and their neighbours, short ones (tables, lists) before prose. */
    private static function condense(string $text): string
    {
        $lines = $seen = [];
        $previous = '';
        foreach (preg_grep(self::CODE, explode("\n", $text), PREG_GREP_INVERT) as $line) {
            // a short line can be the value of several labels ("Ja", "1 Jahr"), it only counts as repeated after the same line
            $key = mb_strlen($line) > 60 ? $line : $previous."\n".$line;
            $previous = $line;
            if (! isset($seen[$key])) {
                $seen[$key] = true;
                $lines[] = self::limit($line, 1500);
            }
        }
        $short = fn (int $i) => isset($lines[$i]) && mb_strlen($lines[$i]) <= 160;
        $data = array_map(fn (string $line) => (bool) preg_match(self::DATA, $line), $lines);
        $keep = [];
        $length = 0;
        foreach (['start', 'care', 'table', 'prose'] as $pass) {
            foreach ($lines as $i => $line) {
                if ($pass === 'start' && $length >= self::FULL_TEXT) {
                    break;
                }
                $wanted = match ($pass) {
                    'start' => true,
                    'care' => (bool) preg_match(self::CARE, $line),
                    // with the lines around it: the label above a value, the next row of the same table
                    'table' => $short($i) && array_filter([$i - 2, $i - 1, $i, $i + 1, $i + 2], fn (int $n) => $short($n) && $data[$n]) !== [],
                    'prose' => $data[$i],
                };
                $size = mb_strlen($line) + 1;
                if (! $wanted || isset($keep[$i]) || ($pass !== 'start' && $length + $size > self::MAX_TEXT)) {
                    continue;
                }
                $keep[$i] = $line;
                $length += $size;
            }
        }
        ksort($keep);

        return self::limit(implode("\n", $keep), self::MAX_TEXT);
    }

    /** Text a visitor copied from the page. */
    public static function fromPaste(string $text): string
    {
        return self::condense(self::limit(self::tidy($text), self::MAX_PASTE));
    }

    private static function tidy(string $text): string
    {
        $text = preg_replace('/[\p{Cf}\p{Co}\x00-\x08\x0b-\x1f\x7f]+/u', '', mb_scrub($text, 'UTF-8'));  // also invisible characters that could hide instructions
        $text = preg_replace('/[^\S\n]+/u', ' ', $text);

        return trim(preg_replace('/ ?\n[ \n]*/', "\n", $text));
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
            return [self::slim($json)];
        }
        $out = [];
        foreach ($json as $value) {
            array_push($out, ...self::products($value, $depth + 1));
        }

        return array_slice($out, 0, 3);
    }

    /** Shop markup without addresses, delivery terms and ratings; long descriptions stand on the page anyway. */
    private static function slim(array $json): array
    {
        $out = [];
        foreach ($json as $key => $value) {
            if (is_string($key) && preg_match('/^(@context|@id|review.*|aggregateRating|image|url|logo|seller|availability|itemCondition|mainEntityOfPage|potentialAction|shippingDetails'
                .'|hasMerchantReturnPolicy|priceValidUntil|validFrom|validThrough|isRelatedTo|isSimilarTo|isAccessoryOrSparePartFor|gtin\d*|productID)$/', $key)) {
                continue;
            }
            $value = is_array($value) ? self::slim($value) : $value;
            if ($value !== [] && $value !== null) {
                $out[$key] = is_string($value) ? self::limit(trim(preg_replace('/\s+/u', ' ', strip_tags($value))), 700) : $value;
            }
        }

        return array_is_list($json) ? array_slice(array_values($out), 0, 3) : $out;
    }

    private static function limit(string $text, int $max): string
    {
        return mb_strlen($text) > $max ? mb_substr($text, 0, $max) : $text;
    }
}
