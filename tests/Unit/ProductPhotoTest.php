<?php

namespace Tests\Unit;

use App\Models\Product;
use Tests\TestCase;

class ProductPhotoTest extends TestCase
{
    public function test_brand_logo_or_missing_image_shows_the_placeholder(): void
    {
        $this->assertSame(Product::PHOTO_PLACEHOLDER, (new Product(['image' => 'assets/brands/pentair.svg']))->photo());
        $this->assertSame(Product::PHOTO_PLACEHOLDER, (new Product(['image' => null]))->photo());
        $this->assertSame('https://apic.fr/1-large_default/zetes.jpg', (new Product(['image' => 'https://apic.fr/1-large_default/zetes.jpg']))->photo());
    }
}
