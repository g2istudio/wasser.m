<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('filter_offers', function (Blueprint $table) {
            // published systems this offer fits; linked only after an admin confirms
            $table->json('pending_product_ids')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('filter_offers', fn (Blueprint $table) => $table->dropColumn('pending_product_ids'));
    }
};
