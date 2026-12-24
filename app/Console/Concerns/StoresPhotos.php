<?php

namespace App\Console\Concerns;

use App\Models\Page;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

/** Loads a photo and keeps it as WebP on our own server. */
trait StoresPhotos
{
    /** Point imported legacy page markup (img src, og:image, JSON-LD) at the local copy. */
    private function rewritePages(string $remote, string $local): void
    {
        $site = config('wasser.site_url');
        foreach ([$remote, htmlspecialchars($remote, ENT_QUOTES), str_replace('/', '\\/', $remote)] as $needle) {
            Page::where('main_html', 'like', '%'.$needle.'%')->orWhere('head_html', 'like', '%'.$needle.'%')->get()
                ->each(function ($page) use ($needle, $local, $site) {
                    $page->main_html = str_replace($needle, '/'.$local, (string) $page->main_html);
                    $page->head_html = str_replace($needle, $site.'/'.$local, (string) $page->head_html);
                    $page->save();
                });
        }
    }

    private function store(string $url, string $path, int $max, int $tries = 1, ?array $crop = null): ?string
    {
        for ($try = 1; $try <= $tries; $try++) {
            try {
                $res = Http::timeout(30)->withHeaders(['User-Agent' => 'Mozilla/5.0 (compatible; WasserMarketBot/1.0; +https://wasser.market)'])->get($url);

                return $res->successful() ? $this->storeWebp($res->body(), $path, $max, $crop) : $this->failed("HTTP {$res->status()}");
            } catch (\Throwable $e) {
                $this->failed($e->getMessage());
            }
        }

        return null;
    }

    /** @param array{int, int, int, int}|null $crop x, y, width, height: cuts wide empty margins off */
    private function storeWebp(string $bytes, string $path, int $max, ?array $crop = null): ?string
    {
        $img = @imagecreatefromstring($bytes);
        if (! $img) {
            return $this->failed('not an image');
        }
        if ($crop) {
            $img = imagecrop($img, array_combine(['x', 'y', 'width', 'height'], $crop));
        }
        imagepalettetotruecolor($img);
        imagecolortransparent($img, -1); // left over from a palette PNG, imagescale() would turn it black
        imagealphablending($img, true);
        imagesavealpha($img, true);
        if (imagesx($img) > $max) {
            $img = imagescale($img, $max);
            imagesavealpha($img, true);
        }
        ob_start();
        imagewebp($img, null, 82);
        Storage::disk('public')->put($path, (string) ob_get_clean());
        imagedestroy($img);

        return $path;
    }

    private function failed(string $why): null
    {
        $this->warn('  '.$why);

        return null;
    }
}
