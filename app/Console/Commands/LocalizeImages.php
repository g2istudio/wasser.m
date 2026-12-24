<?php

namespace App\Console\Commands;

use App\Console\Concerns\StoresPhotos;
use App\Models\Brand;
use App\Models\Product;
use App\Models\ReplacementFilter;
use Illuminate\Console\Command;

/**
 * Downloads product and brand images that are hot-linked from manufacturer
 * sites, stores them as WebP on our own server and points the catalog at them.
 * The original URL stays in extra.image_source for provenance.
 */
class LocalizeImages extends Command
{
    use StoresPhotos;

    protected $signature = 'wasser:localize-images {--limit=0} {--max-width=900} {--only= : products, brands or filters}
        {--slug=* : only these products, stored photos are loaded again from their source} {--dry-run}';

    protected $description = 'Store remote product, brand and filter images locally as WebP';

    public function handle(): int
    {
        $done = $failed = 0;
        $limit = (int) $this->option('limit');
        $only = $this->option('only');
        if ($slugs = $this->option('slug')) {
            return $this->products($slugs);
        }

        foreach ([[Product::class, 'image', 'products'], [Brand::class, 'logo', 'brands']] as [$model, $field, $dir]) {
            if ($only && $only !== $dir) {
                continue;
            }
            $query = $model::query()->where($field, 'like', 'http%');
            foreach ($query->get() as $record) {
                if ($limit && $done + $failed >= $limit) {
                    break 2;
                }
                $url = $record->{$field};
                $this->line("{$dir}/{$record->slug}: {$url}");
                if ($this->option('dry-run')) {
                    continue;
                }
                $path = $this->store($url, "media/{$dir}/{$record->slug}.webp", (int) $this->option('max-width'));
                if (! $path) {
                    $failed++;

                    continue;
                }
                $record->extra = array_merge($record->extra ?? [], ['image_source' => $url]);
                $record->{$field} = 'storage/'.$path;
                if ($record instanceof Product && isset($record->extra['compare_card'])) {
                    $extra = $record->extra;
                    $extra['compare_card']['image'] = 'storage/'.$path;
                    $record->extra = $extra;
                }
                $record->save();
                $this->rewritePages($url, 'storage/'.$path);
                $done++;
            }
        }
        [$filters, $lost] = $only && $only !== 'filters' ? [0, 0] : $this->filterPhotos($limit ? max(0, $limit - $done - $failed) : null);
        $done += $filters;
        $failed += $lost;
        $this->info("Localized: {$done}, failed: {$failed}");

        return self::SUCCESS;
    }

    /** @param list<string> $slugs */
    private function products(array $slugs): int
    {
        $done = $failed = 0;
        foreach ($slugs as $slug) {
            $product = Product::where('slug', $slug)->first();
            $old = (string) $product?->image;
            $url = str_starts_with($old, 'http') ? $old : ($product?->extra['image_source'] ?? '');
            $this->line("products/{$slug}: ".($url ?: 'no source'));
            if ($this->option('dry-run')) {
                continue;
            }
            $path = str_starts_with($url, 'http') ? $this->store($url, "media/products/{$slug}.webp", (int) $this->option('max-width')) : null;
            if (! $path) {
                $failed++;

                continue;
            }
            $extra = array_merge($product->extra ?? [], ['image_source' => $url]);
            if (isset($extra['compare_card'])) {
                $extra['compare_card']['image'] = 'storage/'.$path;
            }
            $product->extra = $extra;
            $product->image = 'storage/'.$path;
            $product->save();
            if ($old === $url) {
                $this->rewritePages($url, 'storage/'.$path);
            }
            $done++;
        }
        $this->info("Localized: {$done}, failed: {$failed}");

        return self::SUCCESS;
    }

    /**
     * Photos of replacement filters and spare parts. One filter fits many devices: every photo is loaded once.
     *
     * @return array{int, int} loaded, failed
     */
    private function filterPhotos(?int $limit): array
    {
        $done = $failed = 0;
        $urls = ReplacementFilter::where('image', 'like', 'http%')->distinct()->pluck('image');
        foreach ($limit === null ? $urls : $urls->take($limit) as $url) {
            $this->line("filters: {$url}");
            if ($this->option('dry-run')) {
                continue;
            }
            $path = $this->store($url, 'media/filters/'.md5($url).'.webp', 480);
            if (! $path) {
                $failed++;

                continue;
            }
            ReplacementFilter::where('image', $url)->toBase()->update(['image' => 'storage/'.$path, 'image_source' => $url]);
            $done++;
        }

        return [$done, $failed];
    }
}
