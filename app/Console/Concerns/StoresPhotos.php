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
        // a stored photo that gets a new name: the text in front of it already is right
        $own = str_starts_with($remote, 'storage/');
        foreach ([$remote, htmlspecialchars($remote, ENT_QUOTES), str_replace('/', '\\/', $remote)] as $needle) {
            Page::where('main_html', 'like', '%'.$needle.'%')->orWhere('head_html', 'like', '%'.$needle.'%')->get()
                ->each(function ($page) use ($needle, $local, $site, $own) {
                    $page->main_html = str_replace($needle, $own ? $local : '/'.$local, (string) $page->main_html);
                    $page->head_html = str_replace($needle, $own ? $local : $site.'/'.$local, (string) $page->head_html);
                    $page->save();
                });
        }
    }

    private function store(string $url, string $path, int $max, int $tries = 1, ?array $crop = null, string $disk = 'public'): ?string
    {
        for ($try = 1; $try <= $tries; $try++) {
            try {
                $res = Http::timeout(30)->withHeaders(['User-Agent' => 'Mozilla/5.0 (compatible; WasserMarketBot/1.0; +https://wasser.market)'])->get($url);

                return $res->successful() ? $this->storeWebp($res->body(), $path, $max, $crop, $disk) : $this->failed("HTTP {$res->status()}");
            } catch (\Throwable $e) {
                $this->failed($e->getMessage());
            }
        }

        return null;
    }

    /** imagescale() loses the transparency with some GD versions and turns it black. */
    private function scaleDown(\GdImage $img, int $width): \GdImage
    {
        $height = max(1, (int) round(imagesy($img) * $width / imagesx($img)));
        $out = imagecreatetruecolor($width, $height);
        imagealphablending($out, false);
        imagesavealpha($out, true);
        imagefill($out, 0, 0, imagecolorallocatealpha($out, 0, 0, 0, 127));
        imagecopyresampled($out, $img, 0, 0, 0, 0, $width, $height, imagesx($img), imagesy($img));

        return $out;
    }

    /** @param array{int, int, int, int}|null $crop x, y, width, height: cuts wide empty margins off */
    private function storeWebp(string $bytes, string $path, int $max, ?array $crop = null, string $disk = 'public'): ?string
    {
        $img = @imagecreatefromstring($bytes);
        if (! $img) {
            return $this->failed('not an image');
        }
        if ($crop) {
            $img = imagecrop($img, array_combine(['x', 'y', 'width', 'height'], $crop));
        }
        imagepalettetotruecolor($img);
        imagecolortransparent($img, -1); // left over from a palette PNG
        imagealphablending($img, true);
        imagesavealpha($img, true);
        if (imagesx($img) > $max) {
            $img = $this->scaleDown($img, $max);
        }
        ob_start();
        imagewebp($img, null, 82);
        $data = (string) ob_get_clean();
        imagedestroy($img);
        // browsers keep /storage files for a year: a changed photo needs a new name
        $path = str_replace('{hash}', substr(md5($data), 0, 8), $path);
        Storage::disk($disk)->put($path, $data);

        return $path;
    }

    private function failed(string $why): null
    {
        $this->warn('  '.$why);

        return null;
    }
}
