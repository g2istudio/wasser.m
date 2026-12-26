<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Reviews found on other sites: our own summary in German and English, the link to the original and the buyer's photos. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('reviews', function (Blueprint $table) {
            $table->unsignedTinyInteger('rating')->nullable()->change(); // some sources show no stars
            $table->text('body_en')->nullable();
            $table->string('source_name')->nullable();
            $table->string('source_url', 700)->nullable();
            $table->date('source_date')->nullable();
            $table->string('source_author')->nullable(); // never public: whom to ask for permission
            $table->json('source_photos')->nullable(); // [{url, path}] on the private disk
            $table->boolean('photo_permission')->default(false);
            $table->string('photo_credit')->nullable();
        });
    }

    public function down(): void
    {
        DB::table('reviews')->whereNotNull('source_url')->delete();
        Schema::table('reviews', function (Blueprint $table) {
            $table->dropColumn(['body_en', 'source_name', 'source_url', 'source_date', 'source_author', 'source_photos', 'photo_permission', 'photo_credit']);
            $table->unsignedTinyInteger('rating')->nullable(false)->change();
        });
    }
};
