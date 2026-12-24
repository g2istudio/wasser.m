<?php

namespace Tests\Feature;

use App\Models\Product;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ProductPhotosTest extends TestCase
{
    use RefreshDatabase;

    private const DEAD = 'https://maker.example/dead.jpg';

    private const GOOD = 'https://maker.example/good.png';

    private function product(string $slug, array $data): Product
    {
        return Product::create($data + ['slug' => $slug, 'brand_name' => 'Acme', 'name' => $slug, 'status' => 'published']);
    }

    private function import(array $entries, array $options = []): void
    {
        $file = tempnam(sys_get_temp_dir(), 'photos');
        file_put_contents($file, json_encode($entries));
        $this->artisan('wasser:import-photos', ['--file' => $file] + $options)->assertSuccessful();
        unlink($file);
    }

    private function png(int $width, int $height): string
    {
        ob_start();
        imagepng(imagecreatetruecolor($width, $height));

        return (string) ob_get_clean();
    }

    public function test_the_data_file_is_complete(): void
    {
        $data = json_decode((string) file_get_contents(database_path('data/product-photos.json')), true);
        $this->assertGreaterThan(70, count($data));
        foreach ($data as $slug => $e) {
            if ($e['image'] === null) {
                $this->assertNotEmpty($e['was'], $slug);

                continue;
            }
            $this->assertMatchesRegularExpression('#^https?://#', $e['source_url'], $slug);
            $this->assertTrue(str_starts_with($e['image'], 'http') || is_file(database_path('data/'.$e['image'])), $slug);
        }
    }

    public function test_only_placeholders_and_dead_addresses_are_replaced(): void
    {
        Storage::fake('public');
        $tries = 0;
        Http::fake(function () use (&$tries) {
            if (++$tries === 1) {
                throw new ConnectionException('reset');
            }

            return Http::response($this->png(400, 100));
        });
        $entry = ['image' => self::GOOD, 'source_url' => 'https://maker.example/p', 'was' => self::DEAD];
        $empty = $this->product('empty', ['image' => null]);
        $logo = $this->product('logo', ['image' => '/assets/brands/acme.svg']);
        $dead = $this->product('dead', ['image' => self::DEAD, 'extra' => ['compare_card' => ['image' => self::DEAD]]]);
        $gone = $this->product('gone', ['image' => self::DEAD]);
        $own = $this->product('own', ['image' => 'storage/uploads/own.webp']);
        $other = $this->product('other', ['image' => 'https://maker.example/other.jpg']);
        $brand = $this->product('brand', ['image' => self::DEAD, 'brand_fields' => ['image']]);
        $entries = array_fill_keys(['empty', 'logo', 'own', 'other', 'brand', 'unknown'], $entry)
            + ['dead' => $entry + ['crop' => [100, 0, 100, 100]], 'gone' => ['image' => null, 'source_url' => null, 'was' => self::DEAD]];

        $this->import($entries, ['--dry-run' => true]);
        $this->assertNull($empty->fresh()->image);
        Http::assertNothingSent();

        $this->import($entries);
        $this->assertMatchesRegularExpression('#^storage/media/products/empty-[a-f0-9]{8}\.webp$#', $empty->fresh()->image);
        $this->assertStringStartsWith('storage/media/products/logo-', $logo->fresh()->image);
        $dead->refresh();
        $this->assertStringStartsWith('storage/media/products/dead-', $dead->image);
        $this->assertSame([self::DEAD, self::GOOD, $dead->image], [$dead->extra['image_previous'], $dead->extra['image_source'], $dead->extra['compare_card']['image']]);
        $this->assertSame(100, imagesx(imagecreatefromstring(Storage::disk('public')->get(substr($dead->image, 8)))));
        $this->assertSame(Product::PHOTO_PLACEHOLDER, $gone->fresh()->photo());
        $this->assertSame(self::DEAD, $gone->fresh()->extra['image_previous']);
        $this->assertSame('storage/uploads/own.webp', $own->fresh()->image);
        $this->assertSame('https://maker.example/other.jpg', $other->fresh()->image);
        $this->assertSame(self::DEAD, $brand->fresh()->image);

        $sent = $tries;
        $this->import($entries);
        $this->assertSame($sent, $tries, 'a second run loads nothing');
    }

    public function test_transparent_palette_photos_stay_transparent_and_only_named_products_are_loaded(): void
    {
        Storage::fake('public');
        $img = imagecreate(1200, 600);
        imagecolortransparent($img, imagecolorallocate($img, 0, 0, 0));
        ob_start();
        imagepng($img);
        Http::fake(['*' => Http::response((string) ob_get_clean())]);
        $this->product('stored', ['image' => 'storage/media/products/stored.webp', 'extra' => ['image_source' => self::GOOD]]);
        \App\Models\Page::create(['path' => 'x', 'type' => 'product', 'main_html' => '<img src="/storage/media/products/stored.webp">', 'head_html' => 'https://wasser.market/storage/media/products/stored.webp']);
        $row = \App\Models\ReplacementFilter::create(['product_id' => Product::where('slug', 'stored')->value('id'), 'name' => 'F', 'image' => 'storage/media/filters/'.md5(self::GOOD).'.webp', 'image_source' => self::GOOD]);
        $this->product('remote', ['image' => self::GOOD]);
        $this->product('other', ['image' => self::GOOD]);

        $this->artisan('wasser:localize-images', ['--slug' => ['stored', 'remote']])->assertSuccessful();

        $this->artisan('wasser:localize-images', ['--filter-file' => [substr(md5(self::GOOD), 0, 8)]])->assertSuccessful();

        $this->assertStringStartsWith('storage/media/products/remote-', Product::where('slug', 'remote')->value('image'));
        $stored = Product::where('slug', 'stored')->value('image');
        $this->assertStringStartsWith('storage/media/products/stored-', $stored);
        $page = \App\Models\Page::where('path', 'x')->first();
        $this->assertSame(['<img src="/'.$stored.'">', 'https://wasser.market/'.$stored], [$page->main_html, $page->head_html]);
        $this->assertStringStartsWith('storage/media/filters/'.md5(self::GOOD).'-', $row->fresh()->image);
        $this->assertSame(self::GOOD, Product::where('slug', 'other')->value('image'));
        $webp = imagecreatefromstring(Storage::disk('public')->get(substr($stored, 8)));
        $this->assertSame(900, imagesx($webp));
        $this->assertGreaterThan(120, imagecolorsforindex($webp, imagecolorat($webp, 1, 1))['alpha']);
    }

    public function test_a_stored_page_shows_the_photo_instead_of_the_brand_logo(): void
    {
        $photo = 'storage/media/products/old.webp';
        $this->product('old', ['image' => $photo]);
        $logo = 'https://wasser.market/assets/brands/acme.png';
        $page = \App\Models\Page::create(['path' => 'products/old', 'type' => 'product',
            'main_html' => '<div class="device-photo"><img alt="Old" src="/assets/img/photo-coming.svg"></div><img src="/assets/brands/acme.png">',
            'head_html' => '<meta property="og:image" content="'.$logo.'">{"image":"'.$logo.'","brand":{"logo":"'.$logo.'"},"primaryImageOfPage":"'.$logo.'"}']);

        $this->import(['old' => ['image' => self::GOOD, 'source_url' => 'https://maker.example/p', 'was' => null]]);

        $page->refresh();
        $full = config('wasser.site_url').'/'.$photo;
        $this->assertSame('<div class="device-photo"><img alt="Old" src="/'.$photo.'"></div><img src="/assets/brands/acme.png">', $page->main_html);
        $this->assertSame('<meta property="og:image" content="'.$full.'">{"image":"'.$full.'","brand":{"logo":"'.$logo.'"},"primaryImageOfPage":"'.$full.'"}', $page->head_html);
    }
}
