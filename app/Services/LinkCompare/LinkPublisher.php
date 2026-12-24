<?php

namespace App\Services\LinkCompare;

use App\Models\Brand;
use App\Models\Category;
use App\Models\LinkCheck;
use App\Models\Product;
use App\Services\PublishGate;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Puts a product read from a visitor's link into the catalogue. It goes live at once, marked needs_check, when nothing
 * speaks against it; otherwise only the visitor sees it and the reasons wait in the admin ("Geprüfte Links").
 * Existing products are never changed from here.
 */
class LinkPublisher
{
    public function __construct(private PublishGate $gate)
    {
    }

    /** Stores the outcome of a finished check. */
    public function settle(LinkCheck $check): void
    {
        [$twin, $certain] = $this->twin($check->data);
        if ($twin && $certain && $twin->status === Product::STATUS_PUBLISHED) {
            $check->update(['match_product_id' => $twin->id]);

            return;
        }
        $hold = $this->reasons($check);
        if ($twin) {
            $hold[] = ($certain ? 'Im Katalog, aber nicht veröffentlicht: ' : 'Vielleicht schon im Katalog: ').$twin->fullName();
        }
        if ($hold) {
            $check->update(['hold_reasons' => array_values(array_unique($hold))]);

            return;
        }
        $this->create($check, true);
    }

    /** The product as read from the page, not saved. */
    public function draft(LinkCheck $check): Product
    {
        $d = $check->data;
        $category = $d['category'] ? Category::where('slug', $d['category'])->first() : null;
        $brand = $this->brand($d['brand']);
        $rates = array_filter($d['removes'], fn ($v) => $v !== '');
        $product = new Product([
            'brand_id' => $brand?->id,
            'brand_name' => $brand?->name ?? $d['brand'],
            'name' => $d['model'],
            'category_id' => $category?->id,
            'category_label' => $category?->name_de,
            'price' => $d['price'],
            'currency' => $d['currency'] ?? 'EUR',
            'source_url' => $check->url,
            'specs' => $d['facts'],
            'care' => array_filter(['removes' => $rates, 'removes_named' => array_keys(array_diff_key($d['removes'], $rates))]) ?: null,
            'extra' => ['link_import' => ['host' => $check->host, 'check' => $check->id, 'price_from' => $d['price_from'] ?? false]],
        ]);
        $product->setRelation('brand', $brand)->setRelation('category', $category)->setRelation('replacementFilters', new Collection)->setRelation('spareParts', new Collection);

        return $product;
    }

    public function create(LinkCheck $check, bool $needsCheck): Product
    {
        return DB::transaction(function () use ($check, $needsCheck) {
            $product = $this->draft($check);
            $product->slug = $this->slug($product->fullName());
            $product->status = Product::STATUS_PUBLISHED;
            $product->needs_check = $needsCheck;
            $product->save();
            foreach ($check->data['filters'] as $i => $f) {
                $product->careItems()->create(['name' => $f['name'], 'filter_type' => $f['type'], 'lifetime_months' => $f['months'], 'price' => $f['price'],
                    'currency' => $check->data['currency'] ?? 'EUR', 'origin' => 'link', 'sort' => $i]);
            }
            $check->update(['product_id' => $product->id]);
            if (! $needsCheck) {
                $this->approve($product);
            }

            return $product;
        });
    }

    /** The admin confirmed the product: it becomes an ordinary card of its brand. */
    public function approve(Product $product): void
    {
        $brand = $product->brand ?? $this->brand($product->brand_name) ?? Brand::create(['name' => $product->brand_name, 'slug' => $this->slug($product->brand_name, Brand::class)]);
        $product->update(['needs_check' => false, 'status' => Product::STATUS_PUBLISHED, 'brand_id' => $brand->id, 'brand_name' => $brand->name]);
        LinkCheck::where('product_id', $product->id)->update(['decision' => 'approved']);
    }

    /** Off the site; the same address or model is not published again by itself. */
    public function reject(Product $product, ?Product $original = null): void
    {
        $product->update(['needs_check' => false, 'status' => Product::STATUS_REVIEW,
            'review_note' => $original ? 'Dublette von '.$original->fullName() : 'Aus einem Besucher-Link, abgelehnt']);
        LinkCheck::where('product_id', $product->id)->update(['decision' => $original ? 'duplicate' : 'rejected', 'match_product_id' => $original?->id]);
    }

    /** @return list<string> German reasons not to publish without the admin */
    private function reasons(LinkCheck $check): array
    {
        $d = $check->data;
        $out = [];
        if ($check->mode !== LinkCheck::MODE_LINK) {
            $out[] = 'Text vom Besucher eingefügt, Seite nicht selbst gelesen';
        }
        if ($d['brand'] === '' || $d['model'] === '') {
            $out[] = 'Marke oder Modell nicht erkannt';
        }
        // "AquirisPro" read as a brand on gewapur.de: the shop's own brand is in the catalogue
        $host = self::key($check->host);
        $brand = self::key($d['brand']);
        $own = Brand::public()->get()->first(fn (Brand $b) => strlen($key = self::key($b->name)) >= 4 && str_contains($host, $key));
        if ($own && $brand !== '' && ! self::overlap(self::key($own->name), $brand)) {
            $out[] = 'Marke unsicher, die Seite gehört zu '.$own->name;
        }
        if (preg_match('/\b(?:gmbh|ag|kg|ohg|ug|e\. ?k\.|ltd|llc|inc|s\.?a\.?r\.?l|sas|s\.?r\.?l|b\.?v|sp\. z o\.o)\.?$/iu', $d['brand'])) {
            $out[] = 'Als Marke steht ein Firmenname';
        }
        if (count($d['facts']) + count($d['removes']) < 2) {
            $out[] = 'Zu wenige Angaben auf der Seite';
        }
        if (LinkCheck::where('url_hash', $check->url_hash)->whereIn('decision', ['rejected', 'duplicate'])->exists()) {
            $out[] = 'Dieser Link wurde schon abgelehnt';
        }
        $today = LinkCheck::whereNotNull('product_id')->where('created_at', '>=', now()->subDay());
        if ((clone $today)->count() >= (int) config('wasser.links.publish_per_day') || $today->where('host', $check->host)->count() >= (int) config('wasser.links.publish_per_host')) {
            $out[] = 'Tageslimit für neue Produkte erreicht';
        }
        // the photo comes later; filters and parts are welcome here when they are filed as such
        $ignored = $d['category'] === 'components' ? ['kein Foto', 'Ersatzteil oder Zubehör'] : ['kein Foto'];

        return array_merge($out, array_diff($this->gate->reasons($this->draft($check)), $ignored));
    }

    /** @return array{0:?Product, 1:bool} a product of this brand with the same (certain) or a similar name */
    private function twin(array $d): array
    {
        [$brand, $model] = [self::key($d['brand']), self::key(self::withoutBrand($d['model'], $d['brand']))];
        if ($brand === '' || $model === '') {
            return [null, false];
        }
        $maybe = null;
        foreach (Product::query()->get(['id', 'brand_name', 'name', 'status', 'needs_check', 'price', 'currency']) as $p) {
            $other = self::key($p->brand_name);
            if ($other !== $brand && ! self::overlap($other, $brand)) {  // "HO3" and "HO3 Filter" may be one brand
                if (mb_strlen($model) >= 6 && str_contains(self::key($p->name), $model)) {
                    $maybe ??= $p;  // the same model under another brand: a page often names the seller as brand
                }
                continue;
            }
            $name = self::key(self::withoutBrand($p->name, $p->brand_name));
            if ($name === $model && $other === $brand) {
                return [$p, true];
            }
            $samePrice = $d['price'] !== null && (float) $p->price === (float) $d['price'] && $p->currency === $d['currency'];  // one device under two names
            if ($name === $model || $samePrice || self::overlap($name, $model) || self::hasWord($p->name, $d['model'])) {
                $maybe ??= $p;
            }
        }

        return [$maybe, false];
    }

    /** Short model names: "K6" in "K6 Smart Umkehrosmose Wasserfilter". */
    private static function hasWord(string $name, string $model): bool
    {
        return (bool) preg_match('/(?<![\p{L}\p{N}])'.preg_quote($model, '/').'(?![\p{L}\p{N}])/iu', $name);
    }

    private static function overlap(string $a, string $b): bool
    {
        return min(strlen($a), strlen($b)) >= 3 && (str_contains($a, $b) || str_contains($b, $a));
    }

    private function brand(string $name): ?Brand
    {
        $key = self::key($name);

        return $key === '' ? null : Brand::public()->get()->first(fn (Brand $b) => self::key($b->name) === $key);
    }

    private function slug(string $name, string $model = Product::class): string
    {
        $base = Str::limit(Str::slug($name), 80, '') ?: 'produkt';
        for ($slug = $base, $i = 2; $model::where('slug', $slug)->exists(); $i++) {
            $slug = $base.'-'.$i;
        }

        return $slug;
    }

    private static function withoutBrand(string $name, string $brand): string
    {
        return $brand === '' ? $name : preg_replace('/^'.preg_quote($brand, '/').'\s+/iu', '', $name);
    }

    private static function key(string $name): string
    {
        return preg_replace('/[^\p{L}\p{N}+]+/u', '', mb_strtolower($name));  // "+" tells models apart
    }
}
