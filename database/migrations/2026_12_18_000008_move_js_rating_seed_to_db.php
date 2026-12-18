<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /** Base ratings that used to be hardcoded in assets/app.js (productRatingSeed). */
    public function up(): void
    {
        foreach (['pearl' => [5, 5], 'hydro' => [4.5, 22]] as $legacyId => [$rating, $count]) {
            DB::table('products')->where('legacy_id', $legacyId)->whereNull('rating')
                ->update(['rating' => $rating, 'reviews_count' => $count]);
        }
    }

    public function down(): void {}
};
