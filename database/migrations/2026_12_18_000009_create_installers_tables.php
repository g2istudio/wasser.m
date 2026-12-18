<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('installers', function (Blueprint $table) {
            $table->id();
            $table->string('slug')->unique();
            $table->string('name');
            $table->string('type')->nullable();
            $table->string('city')->nullable();
            $table->string('region')->nullable();
            $table->json('plz_prefixes')->nullable(); // e.g. ["60","61","65"]: 2-digit postcode areas served
            $table->string('area')->nullable();
            $table->unsignedSmallInteger('radius_km')->nullable();
            $table->json('specialties')->nullable();
            $table->json('services')->nullable(); // [{name, price}]
            $table->string('price_note')->nullable();
            $table->text('about')->nullable();
            $table->string('email')->nullable();
            $table->string('phone')->nullable();
            $table->string('website')->nullable();
            $table->string('hours')->nullable();
            $table->string('image')->nullable();
            $table->decimal('rating', 3, 2)->nullable();
            $table->unsignedInteger('reviews_count')->default(0);
            $table->boolean('verified')->default(false);
            $table->boolean('sample')->default(false); // demo profile: requests go to the platform only
            $table->string('status', 20)->default('pending')->index(); // pending|published|rejected
            $table->timestamps();
        });

        Schema::create('installer_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('installer_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('product_id')->nullable()->constrained()->nullOnDelete();
            $table->string('name');
            $table->string('email');
            $table->string('phone')->nullable();
            $table->string('plz', 10);
            $table->string('need', 60)->nullable();
            $table->text('message')->nullable();
            $table->string('status', 20)->default('new')->index(); // new|forwarded|done|spam
            $table->string('ip_hash', 64)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('installer_requests');
        Schema::dropIfExists('installers');
    }
};
