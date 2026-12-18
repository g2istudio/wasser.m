<?php

namespace App\Console\Commands;

use App\Models\Brand;
use App\Models\Product;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

/**
 * Downloads product and brand images that are hot-linked from manufacturer
 * sites, stores them as WebP on our own server and points the catalog at them.
 * The original URL stays in extra.image_source for provenance.
 */
class LocalizeImages extends Command
{
    protected $signature = 'wasser:localize-images {--limit=0} {--max-width=900} {--dry-run}';

    protected $description = 'Store remote product/brand images locally as WebP';

    public function handle(): int
    {
        $done = $failed = 0;
        $limit = (int) $this->option('limit');

        foreach ([[Product::class, 'image', 'products'], [Brand::class, 'logo', 'brands']] as [$model, $field, $dir]) {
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
                $path = $this->store($url, "media/{$dir}/{$record->slug}.webp");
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
        $this->info("Localized: {$done}, failed: {$failed}");

        return self::SUCCESS;
    }

    /** Point imported legacy page markup (img src, og:image, JSON-LD) at the local copy. */
    private function rewritePages(string $remote, string $local): void
    {
        $site = config('wasser.site_url');
        foreach ([$remote, htmlspecialchars($remote, ENT_QUOTES), str_replace('/', '\\/', $remote)] as $needle) {
            \App\Models\Page::where('main_html', 'like', '%'.$needle.'%')->orWhere('head_html', 'like', '%'.$needle.'%')->get()
                ->each(function ($page) use ($needle, $local, $site) {
                    $page->main_html = str_replace($needle, '/'.$local, (string) $page->main_html);
                    $page->head_html = str_replace($needle, $site.'/'.$local, (string) $page->head_html);
                    $page->save();
                });
        }
    }

    private function store(string $url, string $path): ?string
    {
        try {
            $res = Http::timeout(30)->withHeaders(['User-Agent' => 'Mozilla/5.0 (compatible; WasserMarketBot/1.0; +https://wasser.market)'])->get($url);
            if (! $res->successful()) {
                $this->warn("  HTTP {$res->status()}");

                return null;
            }
            $img = @imagecreatefromstring($res->body());
            if (! $img) {
                $this->warn('  not an image');

                return null;
            }
            imagepalettetotruecolor($img);
            imagealphablending($img, true);
            imagesavealpha($img, true);
            $max = (int) $this->option('max-width');
            if (imagesx($img) > $max) {
                $img = imagescale($img, $max);
                imagesavealpha($img, true);
            }
            ob_start();
            imagewebp($img, null, 82);
            $data = ob_get_clean();
            imagedestroy($img);
            Storage::disk('public')->put($path, $data);

            return $path;
        } catch (\Throwable $e) {
            $this->warn('  '.$e->getMessage());

            return null;
        }
    }
}
