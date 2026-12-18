<?php

namespace App\Support;

use App\Models\Product;
use Illuminate\Support\Facades\Cache;

/** Short hash that changes whenever a product changes (cache-busts /data/catalog.js). */
class CatalogVersion
{
    public static function get(): string
    {
        return Cache::remember('catalog.version', 60, fn () => substr(md5((string) Product::max('updated_at').Product::count()), 0, 8));
    }
}
