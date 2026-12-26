<?php

use App\Models\Product;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** From now on a product's rating comes from its published reviews, those from other sites included. */
return new class extends Migration
{
    public function up(): void
    {
        $rated = DB::table('reviews')->where('status', 'approved')->whereNotNull('rating')
            ->groupBy('product_id')->selectRaw('product_id, avg(rating) as average, count(*) as number')->get();
        foreach ($rated as $r) {
            DB::table('products')->where('id', $r->product_id)->update(['rating' => round($r->average, 2), 'reviews_count' => $r->number]);
        }
        DB::table('products')->whereNotIn('id', $rated->pluck('product_id'))->where(fn ($q) => $q->whereNotNull('rating')->orWhere('reviews_count', '>', 0))
            ->update(['rating' => null, 'reviews_count' => 0]);
        Product::flushCatalogCache();
    }

    public function down(): void
    {
        DB::table('products')->update(['rating' => null, 'reviews_count' => 0]);
        Product::flushCatalogCache();
    }
};
