<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * The static site shipped with one sample review and sample ratings of two products. Real reviews come from the site's form
 * (legacy_id is null). The row is kept as rejected; ratings are only reset where no real approved review exists.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('reviews')->where('legacy_id', 'pearl-8-months')->update(['status' => 'rejected']);
        $rated = DB::table('reviews')->where('status', 'approved')->pluck('product_id');
        DB::table('products')->whereNotIn('id', $rated)->where(fn ($q) => $q->whereNotNull('rating')->orWhere('reviews_count', '>', 0))
            ->update(['rating' => null, 'reviews_count' => 0]);
        DB::table('pages')->where('path', 'like', 'community/%')->update(['in_sitemap' => false]);
        \App\Models\Product::flushCatalogCache();
    }

    public function down(): void
    {
        DB::table('reviews')->where('legacy_id', 'pearl-8-months')->update(['status' => 'approved']);
    }
};
