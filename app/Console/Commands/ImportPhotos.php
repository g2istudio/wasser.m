<?php

namespace App\Console\Commands;

use App\Console\Concerns\StoresPhotos;
use App\Models\Page;
use App\Models\Product;
use Illuminate\Console\Command;

/**
 * Checked device photos for cards that had none or whose address stopped working.
 * A card is only touched while it still shows the placeholder or the address named in "was"; photos uploaded in the
 * admin panel or by the brand stay. An entry without "image" replaces a dead address by the placeholder.
 */
class ImportPhotos extends Command
{
    use StoresPhotos;

    protected $signature = 'wasser:import-photos {--file= : default database/data/product-photos.json} {--dry-run : only show what would change}';

    protected $description = 'Loads the checked device photos onto our own server';

    public function handle(): int
    {
        $file = $this->option('file') ?: database_path('data/product-photos.json');
        $data = is_file($file) ? json_decode((string) file_get_contents($file), true) : null;
        if (! is_array($data)) {
            $this->error("Not readable: {$file}");

            return self::FAILURE;
        }
        $pages = 0;
        $n = ['new photo' => 0, 'placeholder' => 0, 'unchanged' => 0, 'failed' => 0, 'not in the catalogue' => 0];
        foreach ($data as $slug => $entry) {
            $product = Product::where('slug', $slug)->first();
            $result = $product ? $this->apply($product, $entry) : 'not in the catalogue';
            $n[$result]++;
            if ($product && ! $this->option('dry-run')) {
                $pages += (int) $this->showOnStoredPage($product);
            }
            if ($result !== 'unchanged') {
                $this->line("{$slug}: {$result}");
            }
        }
        if ($this->option('dry-run')) {
            $this->warn('Dry run: nothing was saved.');
        } elseif ($n['new photo'] + $n['placeholder']) {
            Product::flushCatalogCache();
        }
        foreach ($n + ['stored pages updated' => $pages] as $what => $count) {
            $this->line("{$what}: {$count}");
        }

        return self::SUCCESS;
    }

    /** @param array{image: ?string, source_url: ?string, was: ?string, crop?: array{int, int, int, int}} $entry */
    private function apply(Product $product, array $entry): string
    {
        $old = (string) $product->image;
        $isPlaceholder = $product->photo() === Product::PHOTO_PLACEHOLDER;
        $isDead = $old !== '' && $old === ($entry['was'] ?? null);
        if (in_array('image', $product->brand_fields ?? [], true) || ! ($isDead || ($isPlaceholder && $entry['image']))) {
            return 'unchanged';
        }
        $result = $entry['image'] ? 'new photo' : 'placeholder';
        if ($this->option('dry-run')) {
            return $result;
        }
        $new = null;
        if ($entry['image']) {
            $path = "media/products/{$product->slug}-{hash}.webp";
            // photos from a brochure or saved by hand lie next to the data file
            $path = str_starts_with($entry['image'], 'http')
                ? $this->store($entry['image'], $path, 900, 4, $entry['crop'] ?? null)
                : $this->storeWebp((string) file_get_contents(database_path('data/'.$entry['image'])), $path, 900);
            if (! $path) {
                return 'failed';
            }
            $new = 'storage/'.$path;
        }
        $extra = $product->extra ?? [];
        if ($old !== '') {
            $extra['image_previous'] = $old;
        }
        if ($new) {
            $extra['image_source'] = str_starts_with($entry['image'], 'http') ? $entry['image'] : $entry['source_url'];
            $extra['image_source_page'] = $entry['source_url'];
        }
        if (isset($extra['compare_card'])) {
            $extra['compare_card']['image'] = $new ?? Product::PHOTO_PLACEHOLDER;
        }
        $product->extra = $extra;
        $product->image = $new;
        $product->save();
        if ($isDead) {
            $this->rewritePages($old, $new ?? Product::PHOTO_PLACEHOLDER);
        }

        return $result;
    }

    /** Imported legacy pages keep their own markup: a placeholder or a brand logo in the photo's place is swapped there too. */
    private function showOnStoredPage(Product $product): bool
    {
        $photo = $product->photo();
        $page = Page::where('path', 'products/'.$product->slug)->first();
        if (! $page || $photo === Product::PHOTO_PLACEHOLDER) {
            return false;
        }
        $photo = str_starts_with($photo, 'http') ? $photo : '/'.ltrim($photo, '/');
        $full = str_starts_with($photo, 'http') ? $photo : config('wasser.site_url').$photo;
        $standIn = '[^"]*(?:assets\\\\?/brands\\\\?/|photo-coming\.svg)[^"]*';
        $meta = '#((?:property="og:image"|name="twitter:image") content="|"(?:image|primaryImageOfPage)":\s*")'.$standIn.'"#';
        foreach (['main_html', 'head_html'] as $field) {
            $html = preg_replace_callback($meta, fn ($m) => $m[1].$full.'"', (string) $page->$field);
            $page->$field = preg_replace_callback('#(<div class="device-photo">\s*<img [^>]*?src=")'.$standIn.'"#', fn ($m) => $m[1].e($photo).'"', $html);
        }

        return $page->isDirty() && $page->save();
    }
}
