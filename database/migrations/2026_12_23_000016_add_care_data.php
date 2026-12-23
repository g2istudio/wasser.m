<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('replacement_filters', function (Blueprint $table) {
            $table->string('kind', 16)->default('filter')->index(); // filter | part
            $table->text('image')->nullable();
            $table->text('image_source')->nullable();               // original URL once the photo is stored locally
            $table->decimal('lifetime_min_months', 5, 1)->nullable(); // "6–12 months": lifetime_months keeps the upper end
            $table->unsignedSmallInteger('pack_size')->default(1);   // pieces in one pack, each lasts lifetime_months
            $table->boolean('counts')->default(true);                // false: alternative or set, not added to the yearly cost
            $table->boolean('visible')->default(true);
            $table->smallInteger('sort')->default(0);
            $table->date('checked_at')->nullable();                  // price and link read on this day
        });
        Schema::table('products', function (Blueprint $table) {
            // reduction rates, household size, warranty, spare part supply, videos (App\Support\Care)
            $table->json('care')->nullable();
        });
        Schema::table('brands', function (Blueprint $table) {
            $table->json('service')->nullable(); // public customer service: url, phone, email
        });
    }

    public function down(): void
    {
        Schema::table('replacement_filters', function (Blueprint $table) {
            $table->dropIndex(['kind']);
            $table->dropColumn(['kind', 'image', 'image_source', 'lifetime_min_months', 'pack_size', 'counts', 'visible', 'sort', 'checked_at']);
        });
        Schema::table('products', fn (Blueprint $table) => $table->dropColumn('care'));
        Schema::table('brands', fn (Blueprint $table) => $table->dropColumn('service'));
    }
};
