<?php

namespace App\Services\LinkCompare;

use App\Models\Product;

/**
 * Finds the product of a freshly read page in our catalogue without asking Claude. Only certain matches count: the same
 * GTIN, the brand with the same article number, or the brand with exactly the same model. Whatever leaves a doubt
 * ("Pro 600" and "Pro 600 Max") is read by Claude.
 */
class CatalogMatch
{
    /** Words that say what a device is, not which one. Installation, tank, size and "Ersatzfilter" do tell products apart. */
    private const GENERIC = '/^(?:umkehrosmoseanlage|osmoseanlage|osmosegerät|umkehrosmosegerät|umkehrosmosesystem|umkehrosmoseanlagen|wasserfilter|trinkwasserfilter|wasserfiltersystem'
        .'|wasserfilteranlage|anlage|system|reverse|osmosis|water|purifier|osmoseur|kaufen|online|shop|original|neu|new|the|der|die|das|by|von)$/u';

    /** @param Product[]|\Illuminate\Support\Collection<int, Product>|null $products */
    public static function find(string $html, string $host, ?iterable $products = null): ?Product
    {
        $page = self::identity($html);
        $products = collect($products ?? Product::published()->get(['id', 'slug', 'brand_id', 'brand_name', 'name', 'specs', 'status', 'needs_check', 'source_url']));
        if (count($page['gtins']) === 1) {
            $same = $products->filter(fn (Product $p) => in_array($page['gtins'][0], self::numbers($p, '/\b(?:ean|gtin)/i', true), true));
            if ($same->count() === 1) {
                return $same->first();
            }
        }
        $ours = $products->filter(fn (Product $p) => self::sameBrand($p, $page, $host));
        if (count($page['articles']) === 1 && strlen($page['articles'][0]) >= 4) {
            $same = $ours->filter(fn (Product $p) => in_array($page['articles'][0], self::numbers($p, '/^(?:artikel|sku|mpn|modellnummer|herstellernummer)/i'), true)
                || (preg_match('/\d/', $page['articles'][0]) && self::model($p->name, $p->brand_name) === $page['articles'][0]));
            if ($same->count() === 1) {
                return $same->first();
            }
        }
        $same = $ours->filter(function (Product $p) use ($page) {
            $model = self::model($p->name, $p->brand_name);
            if (strlen($model) < 3 || ! preg_match('/\d|\p{L}{4}/u', $model)) {
                return false;
            }
            $names = array_map(fn (string $name) => self::model($name, $p->brand_name), $page['names']);

            return $names !== [] && array_unique($names) === [$model];
        });

        return $same->count() === 1 ? $same->first() : null;
    }

    /** @return array{names:list<string>, brand:string, gtins:list<string>, articles:list<string>} what the page says about its product in headings and shop markup */
    public static function identity(string $html): array
    {
        $doc = new \DOMDocument;
        $before = libxml_use_internal_errors(true);
        $doc->loadHTML('<?xml encoding="UTF-8">'.$html, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING | LIBXML_COMPACT);
        libxml_clear_errors();
        libxml_use_internal_errors($before);
        $xpath = new \DOMXPath($doc);
        $out = ['names' => [], 'brand' => '', 'gtins' => [], 'articles' => []];
        $headings = $xpath->query('//h1');
        if ($headings->length === 1) {
            $out['names'][] = $headings->item(0)->textContent;
        }
        $nodes = [];
        foreach ($xpath->query('//script[contains(@type, "ld+json")]') as $script) {
            array_push($nodes, ...self::products(json_decode(trim($script->textContent), true)));
        }
        $names = array_unique(array_map(fn (array $n) => self::key(self::text($n['name'] ?? '')), $nodes));
        if (count($names) === 1) {  // several products in the markup: it does not say which one the page is about
            $out['names'][] = self::text($nodes[0]['name'] ?? '');
            foreach ($nodes as $node) {
                $brand = $node['brand'] ?? '';
                $out['brand'] = $out['brand'] ?: self::text(is_array($brand) ? ($brand['name'] ?? '') : $brand);
                array_walk_recursive($node, function ($value, $key) use (&$out) {
                    if (is_string($key) && preg_match('/^gtin\d*$/i', $key) && ($gtin = self::gtin($value))) {
                        $out['gtins'][] = $gtin;
                    } elseif (in_array($key, ['sku', 'mpn'], true) && is_scalar($value) && ($article = self::key((string) $value)) !== '') {
                        $out['articles'][] = $article;
                    }
                });
            }
        }
        $out['names'] = array_values(array_filter(array_map('trim', $out['names'])));
        $out['gtins'] = array_values(array_unique($out['gtins']));
        $out['articles'] = array_values(array_unique($out['articles']));

        return $out;
    }

    private static function products(mixed $json, int $depth = 0): array
    {
        if (! is_array($json) || $depth > 4) {
            return [];
        }
        if (array_intersect((array) ($json['@type'] ?? []), ['Product', 'ProductGroup', 'IndividualProduct'])) {
            unset($json['isRelatedTo'], $json['isSimilarTo'], $json['isAccessoryOrSparePartFor'], $json['review']);

            return [$json];
        }

        return array_merge([], ...array_map(fn ($value) => self::products($value, $depth + 1), array_values($json)));
    }

    /** The markup names this brand, or without one the heading or the shop's address does. */
    private static function sameBrand(Product $product, array $page, string $host): bool
    {
        $brand = self::key($product->brand_name);
        if ($brand === '') {
            return false;
        }
        if ($page['brand'] !== '') {
            return self::key($page['brand']) === $brand;
        }
        foreach ($page['names'] as $name) {
            if (preg_match('/(?<![\p{L}\p{N}])'.preg_quote($product->brand_name, '/').'(?![\p{L}\p{N}])/iu', $name)) {
                return true;
            }
        }

        return strlen($brand) >= 4 && str_contains(self::key($host), $brand);
    }

    /** @return list<string> article numbers or GTINs in the product's data */
    private static function numbers(Product $product, string $label, bool $gtin = false): array
    {
        $out = [];
        foreach ($product->specs ?? [] as $key => $value) {
            if (is_scalar($value) && preg_match($label, (string) $key)) {
                $out[] = $gtin ? self::gtin($value) : self::key((string) $value);
            }
        }

        return array_filter($out);
    }

    /** 13 digits with a correct check digit, or null */
    private static function gtin(mixed $value): ?string
    {
        $digits = is_scalar($value) ? preg_replace('/[\s-]+/', '', (string) $value) : '';
        if (! preg_match('/^(?:\d{8}|\d{12,14})$/', $digits) || (int) $digits === 0) {
            return null;
        }
        $digits = str_pad($digits, 14, '0', STR_PAD_LEFT);
        $sum = 0;
        foreach (str_split($digits) as $i => $digit) {
            $sum += (int) $digit * ($i % 2 === 0 ? 3 : 1);
        }

        return $sum % 10 === 0 ? $digits : null;
    }

    /** "Umkehrosmoseanlage AquaNova Pro 600" of AquaNova => "pro600" */
    private static function model(string $name, string $brand): string
    {
        $name = preg_replace('/(?<![\p{L}\p{N}])'.preg_quote($brand, '/').'(?![\p{L}\p{N}])/iu', ' ', self::text($name));
        $words = preg_split('/[^\p{L}\p{N}+.,]+/u', mb_strtolower($name), -1, PREG_SPLIT_NO_EMPTY);

        return self::key(implode('', array_filter($words, fn (string $w) => ! preg_match(self::GENERIC, trim($w, '.,')))));
    }

    private static function text(mixed $value): string
    {
        return trim(preg_replace('/\s+/u', ' ', html_entity_decode(is_scalar($value) ? (string) $value : '', ENT_QUOTES | ENT_HTML5, 'UTF-8')));
    }

    private static function key(string $name): string
    {
        return preg_replace('/[^\p{L}\p{N}+]+/u', '', mb_strtolower($name));  // "+" tells models apart
    }
}
