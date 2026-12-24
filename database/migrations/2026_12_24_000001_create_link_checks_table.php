<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Product pages of other shops that visitors pasted on /compare.
        Schema::create('link_checks', function (Blueprint $table) {
            $table->id();
            $table->string('token', 40)->unique();
            $table->char('url_hash', 64)->index();          // sha256 of the normalised address
            $table->string('url', 2048);
            $table->string('host')->index();
            $table->string('mode', 8)->default('link');     // link: read by the server | text: pasted by the visitor
            $table->string('status', 16)->default('queued')->index(); // queued|reading|extracting|done|failed
            $table->string('error', 32)->nullable();
            $table->json('data')->nullable();               // extracted values with their quotes
            $table->json('hold_reasons')->nullable();       // why the product was not published by itself
            $table->foreignId('product_id')->nullable()->constrained()->nullOnDelete();       // product created from this link
            $table->foreignId('match_product_id')->nullable()->constrained('products')->nullOnDelete(); // already in the catalogue
            $table->string('decision', 16)->nullable()->index(); // approved|rejected|duplicate (admin)
            $table->unsignedInteger('requests')->default(1);
            $table->unsignedInteger('input_tokens')->default(0);
            $table->unsignedInteger('output_tokens')->default(0);
            $table->string('ip_hash', 64)->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamps();
        });

        // Public, but still to be confirmed by the admin (yellow in the product list).
        Schema::table('products', function (Blueprint $table) {
            $table->boolean('needs_check')->default(false)->index();
        });
    }

    public function down(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->dropIndex(['needs_check']);
            $table->dropColumn('needs_check');
        });
        Schema::dropIfExists('link_checks');
    }
};
