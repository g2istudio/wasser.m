<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Drinking water data per postcode area, always with the supplier's source. */
    public function up(): void
    {
        Schema::create('water_regions', function (Blueprint $table) {
            $table->id();
            $table->string('plz_prefix', 5)->index(); // longest match wins: "10" < "101" < "10115"
            $table->string('city')->nullable();
            $table->string('supplier')->nullable();
            $table->decimal('hardness_min_dh', 4, 1)->nullable();
            $table->decimal('hardness_max_dh', 4, 1)->nullable();
            $table->decimal('nitrate_mg_l', 5, 1)->nullable();
            $table->decimal('chloride_mg_l', 6, 1)->nullable();
            $table->decimal('sodium_mg_l', 6, 1)->nullable();
            $table->string('source_url', 2048);
            $table->date('measured_on')->nullable();
            $table->text('notes')->nullable();
            $table->boolean('verified')->default(false);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('water_regions');
    }
};
