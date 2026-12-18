<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('categories', function (Blueprint $table) {
            $table->unsignedSmallInteger('sort')->default(100)->after('icon');
            $table->text('description_de')->nullable()->after('sort');
            $table->text('description_en')->nullable()->after('description_de');
        });
    }

    public function down(): void
    {
        Schema::table('categories', fn (Blueprint $t) => $t->dropColumn(['sort', 'description_de', 'description_en']));
    }
};
