<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** The wording of an external review, shown instead of our summary. "body" and "body_en" stay as the short version. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('reviews', function (Blueprint $table) {
            $table->text('original_body')->nullable();
            $table->string('original_locale', 5)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('reviews', fn (Blueprint $table) => $table->dropColumn(['original_body', 'original_locale']));
    }
};
