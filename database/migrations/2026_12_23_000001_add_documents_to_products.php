<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            // manufacturer PDFs (brochure, data sheet, manual) with the values read from them
            $table->json('documents')->nullable();
            $table->timestamp('documents_checked_at')->nullable()->index();
        });
    }

    public function down(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->dropColumn(['documents', 'documents_checked_at']);
        });
    }
};
