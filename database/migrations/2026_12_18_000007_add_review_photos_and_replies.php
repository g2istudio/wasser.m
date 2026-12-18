<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('reviews', function (Blueprint $table) {
            $table->json('photos')->nullable()->after('cons');
            $table->string('purchase_note', 191)->nullable()->after('photos'); // shop / order number given by the author, checked by moderation
            $table->text('brand_reply')->nullable()->after('purchase_note');
            $table->string('brand_reply_author', 120)->nullable()->after('brand_reply');
            $table->timestamp('brand_reply_at')->nullable()->after('brand_reply_author');
        });
    }

    public function down(): void
    {
        Schema::table('reviews', function (Blueprint $table) {
            $table->dropColumn(['photos', 'purchase_note', 'brand_reply', 'brand_reply_author', 'brand_reply_at']);
        });
    }
};
