<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('reviews', function (Blueprint $table) {
            $table->json('scores')->nullable()->after('body');
            $table->json('pros')->nullable()->after('scores');
            $table->json('cons')->nullable()->after('pros');
            $table->string('locale', 2)->nullable()->after('country');
        });
    }

    public function down(): void
    {
        Schema::table('reviews', function (Blueprint $table) {
            $table->dropColumn(['scores', 'pros', 'cons', 'locale']);
        });
    }
};
