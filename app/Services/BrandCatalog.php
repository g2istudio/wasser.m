<?php

namespace App\Services;

use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;
use App\Models\User;
use App\Support\BrandText;
use App\Support\SpecLabels;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/** Everything a brand representative may change. Each changed field is remembered so imports leave it alone. */
class BrandCatalog
{
    /** Form state for a product; specs, certificates and filters become editable rows. */
    public function toForm(Product $p): array
    {
        $specs = [];
        foreach ($p->specs ?? [] as $key => $value) {
            if (! is_array($value) && $value !== null && $value !== '') {
                $specs[] = ['key' => (string) $key, 'label' => SpecLabels::label((string) $key), 'value' => self::specText($value)];
            }
        }

        return [
            'brand_id' => $p->brand_id,
            'name' => $p->name,
            'category_id' => $p->category_id,
            'summary' => $p->summary,
            'price' => $p->price,
            'currency' => $p->currency ?: 'EUR',
            'price_excl_vat' => (bool) ($p->extra['price_excl_vat'] ?? false),
            'source_url' => $p->source_url,
            'specs' => $specs,
            'certificates' => array_values($p->extra['brand_certificates'] ?? []),
            'filters' => $p->replacementFilters()->get(['name', 'model_number', 'lifetime_months', 'price', 'source_url'])
                ->map->only(['name', 'model_number', 'lifetime_months', 'price', 'source_url'])->all(),
        ];
    }

    public function create(array $data, User $user, bool $submit): Product
    {
        $brand = $this->brandFor($user, (int) ($data['brand_id'] ?? 0));
        $name = BrandText::clean($data['name']);
        $base = Str::limit(Str::slug($brand->slug.' '.$name), 180, '');
        for ($slug = $base, $n = 2; Product::where('slug', $slug)->exists(); $n++) {
            $slug = $base.'-'.$n;
        }
        $product = new Product(['slug' => $slug, 'legacy_id' => $slug, 'brand_id' => $brand->id, 'brand_name' => $brand->name,
            'status' => $submit ? Product::STATUS_SUBMITTED : Product::STATUS_DRAFT, 'extra' => ['created_by' => 'brand-portal']]);
        $this->write($product, $data, $user);

        return $product;
    }

    public function update(Product $product, array $data, User $user): Product
    {
        $this->brandFor($user, (int) $product->brand_id);
        $this->write($product, $data, $user);

        return $product;
    }

    /** A draft, a sent-back or an automatically found product goes to the admin for publication. */
    public function submit(Product $product, User $user): void
    {
        $this->brandFor($user, (int) $product->brand_id);
        abort_unless(in_array($product->status, [Product::STATUS_DRAFT, Product::STATUS_REVIEW], true), 409);
        $product->update(['status' => Product::STATUS_SUBMITTED, 'review_note' => null]);
    }

    public function withdraw(Product $product, User $user): void
    {
        $this->brandFor($user, (int) $product->brand_id);
        abort_unless($product->status === Product::STATUS_PUBLISHED, 409);
        $product->update(['status' => Product::STATUS_WITHDRAWN]);
    }

    /** Only products that were public before; everything else goes through submit(). */
    public function restore(Product $product, User $user): void
    {
        $this->brandFor($user, (int) $product->brand_id);
        abort_unless($product->status === Product::STATUS_WITHDRAWN, 409);
        $product->update(['status' => Product::STATUS_PUBLISHED]);
    }

    public function updateBrand(Brand $brand, array $data, User $user): void
    {
        $this->brandFor($user, $brand->id);
        $brand->fill([
            'description_de' => BrandText::clean($data['description_de'] ?? null) ?: null,
            'description_en' => BrandText::clean($data['description_en'] ?? null) ?: null,
            'country' => BrandText::clean($data['country'] ?? null) ?: null,
            'founded' => $data['founded'] ?? null,
            'website' => self::url($data['website'] ?? null),
        ]);
        if (! empty($data['new_logo'])) {
            $brand->logo = $this->storeImage($data['new_logo'], "media/brands/{$brand->slug}-".Str::lower(Str::random(6)).'.webp', 600);
        }
        if ($brand->isDirty()) {
            $brand->portal_edited_at = now();
            $brand->save();
        }
    }

    private function brandFor(User $user, int $brandId): Brand
    {
        abort_unless(in_array($brandId, $user->brandIds(), true), 403);

        return Brand::findOrFail($brandId);
    }

    private function write(Product $p, array $data, User $user): void
    {
        DB::transaction(function () use ($p, $data, $user) {
            $before = $p->exists ? $this->snapshot($p) : [];

            $category = Category::find($data['category_id'] ?? null);
            $p->name = BrandText::clean($data['name']);
            $p->summary = BrandText::clean($data['summary'] ?? null) ?: null;
            if ($category && $category->id !== $p->category_id) {
                $p->category_id = $category->id;
                $p->category_label = $category->name_en;
            }
            $p->price = is_numeric($data['price'] ?? null) ? round((float) $data['price'], 2) : null;
            $p->currency = in_array($data['currency'] ?? null, Product::CURRENCIES, true) ? $data['currency'] : ($p->currency ?: 'EUR');
            $p->source_url = self::url($data['source_url'] ?? null);
            $p->specs = $this->specs($p->specs ?? [], $data['specs'] ?? []);

            $certificates = [];
            foreach ($data['certificates'] ?? [] as $c) {
                if (($name = BrandText::clean((string) ($c['name'] ?? ''))) !== '') {
                    $certificates[] = ['name' => $name, 'issuer' => BrandText::clean($c['issuer'] ?? null) ?: null, 'url' => self::url($c['url'] ?? null)];
                }
            }
            $extra = $p->extra ?? [];
            $extra['price_excl_vat'] = (bool) ($data['price_excl_vat'] ?? false);
            if ($certificates || isset($extra['brand_certificates'])) {
                $extra['brand_certificates'] = $certificates;
            }
            $p->extra = $extra;
            if (! empty($data['new_image'])) {
                $p->image = $this->storeImage($data['new_image'], "media/products/{$p->slug}-".Str::lower(Str::random(6)).'.webp', 1200);
            }

            $filters = $this->filters($data['filters'] ?? [], $p->currency);
            $oldFilters = $p->exists ? $this->filters($this->toForm($p)['filters'], $p->currency) : [];

            $changes = [];
            foreach ($this->snapshot($p) as $field => $new) {
                $old = $before[$field] ?? null;
                if (json_encode($old) !== json_encode($new)) {
                    $changes[$field] = [$old, $new];
                }
            }
            if ($filters !== $oldFilters) {
                $changes['filters'] = [array_column($oldFilters, 'name'), array_column($filters, 'name')];
            }
            if (! $changes) {
                return;
            }

            $wasPublished = $p->exists && $p->status === Product::STATUS_PUBLISHED;
            $p->brand_fields = array_values(array_unique(array_merge($p->brand_fields ?? [], array_keys($changes))));
            $p->save();
            if (isset($changes['filters'])) {
                $this->syncFilters($p, $filters);
                Product::flushCatalogCache();
            }
            // published products change at once; the admin keeps a record of who changed what
            if ($wasPublished) {
                $p->drafts()->create(['source' => 'brand', 'user_id' => $user->id, 'changes' => $changes, 'proposed' => [], 'status' => 'applied', 'decided_at' => now()]);
            }
        });
    }

    /** Lockable field => current value. */
    private function snapshot(Product $p): array
    {
        return [
            'name' => $p->name,
            'summary' => $p->summary,
            'category' => $p->category_id,
            'price' => $p->price === null ? null : trim($p->price.' '.$p->currency.(($p->extra['price_excl_vat'] ?? false) ? ' zzgl. MwSt.' : '')),
            'source_url' => $p->source_url,
            'image' => $p->image,
            'specs' => $p->specs ?: null,
            'certificates' => ($p->extra['brand_certificates'] ?? null) ?: null,
        ];
    }

    /** Rows back to key => value. Untouched rows keep their machine key and typed value; nested data is not editable and stays. */
    private function specs(array $current, array $rows): array
    {
        $out = [];
        foreach ($rows as $row) {
            $label = BrandText::clean((string) ($row['label'] ?? ''));
            $value = BrandText::clean((string) ($row['value'] ?? ''));
            if ($label === '' || $value === '') {
                continue;
            }
            $key = (string) ($row['key'] ?? '');
            if (! array_key_exists($key, $current) || BrandText::clean(SpecLabels::label($key)) !== $label) {
                $key = SpecLabels::keyFor($label) ?? $label;
            }
            $old = $current[$key] ?? null;
            $out[$key] = $old !== null && ! is_array($old) && BrandText::clean(self::specText($old)) === $value ? $old : $value;
        }

        return $out + array_filter($current, 'is_array');
    }

    private static function specText(mixed $value): string
    {
        return is_bool($value) ? ($value ? 'Ja' : 'Nein') : (string) $value;
    }

    /** Known rows are updated, so that photo, interval range and pack size survive an edit in the portal. */
    private function syncFilters(Product $p, array $filters): void
    {
        $old = $p->replacementFilters()->get();
        foreach ($filters as $i => $f) {
            $row = $old->first(fn ($o) => $o->name === $f['name'])
                ?? $old->first(fn ($o) => $f['model_number'] && $o->model_number === $f['model_number'])
                ?? $old->first(fn ($o) => $f['source_url'] && $o->source_url === $f['source_url']);
            if (! $row) {
                $p->replacementFilters()->create($f + ['sort' => $i]);

                continue;
            }
            $old = $old->reject(fn ($o) => $o->is($row));
            if ($row->lifetime_months !== $f['lifetime_months']) {
                $f['lifetime_min_months'] = null;
            }
            $row->update($f + ['sort' => $i]);
        }
        $old->each->delete();
    }

    private function filters(array $rows, string $currency): array
    {
        $out = [];
        foreach ($rows as $f) {
            if (($name = BrandText::clean((string) ($f['name'] ?? ''))) === '') {
                continue;
            }
            $out[] = [
                'name' => mb_substr($name, 0, 255),
                'model_number' => BrandText::clean($f['model_number'] ?? null) ?: null,
                'lifetime_months' => is_numeric($f['lifetime_months'] ?? null) ? (float) $f['lifetime_months'] : null,
                'price' => is_numeric($f['price'] ?? null) ? (float) $f['price'] : null,
                'currency' => $currency,
                'source_url' => self::url($f['source_url'] ?? null),
                'origin' => 'brand',
            ];
        }

        return $out;
    }

    /** Links end up in href attributes: http(s) only. */
    private static function url(?string $url): ?string
    {
        $url = trim((string) $url);

        return preg_match('#^https?://[^\s"<>]+$#i', $url) ? $url : null;
    }

    /** Re-encoding drops EXIF data (location) and anything that is not a picture. */
    private function storeImage(string $upload, string $path, int $max): string
    {
        $disk = Storage::disk('public');
        // the path comes from the form state: never read or delete anything but a fresh portal upload
        abort_unless(preg_match('#^brand-uploads/[A-Za-z0-9._-]+$#', $upload) && $disk->exists($upload), 422);
        $img = @imagecreatefromstring((string) $disk->get($upload));
        $disk->delete($upload);
        abort_unless((bool) $img, 422);
        imagepalettetotruecolor($img);
        imagecolortransparent($img, -1); // left over from a palette PNG
        imagealphablending($img, true);
        imagesavealpha($img, true);
        $scale = min(1, $max / max(imagesx($img), imagesy($img)));
        if ($scale < 1) {
            // not imagescale(): it loses the transparency with some GD versions
            [$w, $h] = [max(1, (int) (imagesx($img) * $scale)), max(1, (int) (imagesy($img) * $scale))];
            $small = imagecreatetruecolor($w, $h);
            imagealphablending($small, false);
            imagesavealpha($small, true);
            imagecopyresampled($small, $img, 0, 0, 0, 0, $w, $h, imagesx($img), imagesy($img));
            $img = $small;
        }
        ob_start();
        imagewebp($img, null, 84);
        $disk->put($path, ob_get_clean());

        return 'storage/'.$path;
    }
}
