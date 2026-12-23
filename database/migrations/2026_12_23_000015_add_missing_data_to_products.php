<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            // what the manufacturer has to be asked for (App\Support\MissingData)
            $table->json('missing_fields')->nullable();
            // questions that make no sense for this device
            $table->json('missing_na')->nullable();
            // free question or remark for the letter ("two sources name different weights")
            $table->text('missing_note')->nullable();
            // the manufacturer's page and PDFs were read: what is still missing is really not published
            $table->timestamp('sources_checked_at')->nullable()->index();
        });
    }

    public function down(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->dropColumn(['missing_fields', 'missing_na', 'missing_note', 'sources_checked_at']);
        });
    }
};
