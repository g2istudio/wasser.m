<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('brands', function (Blueprint $table) {
            // null = public; pending = in a discovery batch, hidden until approved; declined = hidden
            $table->string('discovery_status', 16)->nullable()->index();
        });

        Schema::create('discovery_batches', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('number')->unique();
            $table->string('status', 16)->default('crawling'); // crawling | ready | approved
            $table->timestamp('ready_at')->nullable();
            $table->timestamp('notified_at')->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('company_candidates', function (Blueprint $table) {
            $table->id();
            $table->string('domain')->unique();
            $table->string('name');
            $table->string('country', 2)->nullable();
            $table->string('language', 5)->nullable();
            $table->string('kind', 16)->nullable();
            $table->decimal('confidence', 3, 2)->nullable();
            $table->integer('score')->default(0);
            $table->unsignedInteger('hits')->default(1);
            $table->string('title')->nullable();
            $table->text('description')->nullable();
            $table->string('reason')->nullable();
            $table->string('source_query')->nullable();
            $table->string('source_url', 2048)->nullable();
            // candidate | unvetted | rejected | existing | crawling | ready | empty | approved | declined
            $table->string('status', 16)->default('candidate')->index();
            $table->foreignId('discovery_batch_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('brand_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('crawl_source_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedInteger('products_count')->default(0);
            $table->unsignedInteger('filters_count')->default(0);
            $table->unsignedInteger('contacts_count')->default(0);
            $table->timestamps();
        });

        // Business contacts the company publishes on its own website. Admin only, never shown on the site.
        Schema::create('brand_contacts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('brand_id')->constrained()->cascadeOnDelete();
            $table->string('name')->nullable();
            $table->string('role')->nullable();
            $table->string('email')->nullable();
            $table->string('phone', 40)->nullable();
            $table->string('kind', 16)->default('general');
            $table->string('source_url', 2048)->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        // Replacement filter pages found on brand sites, matched to the brand's systems.
        Schema::create('filter_offers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('brand_id')->constrained()->cascadeOnDelete();
            $table->string('url_hash', 40)->unique();
            $table->string('url', 2048);
            $table->string('name');
            $table->string('model_number')->nullable();
            $table->decimal('price', 8, 2)->nullable();
            $table->string('currency', 3)->default('EUR');
            $table->decimal('lifetime_months', 5, 1)->nullable();
            $table->string('image', 2048)->nullable();
            $table->mediumText('text')->nullable();
            $table->unsignedInteger('matched_products')->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('filter_offers');
        Schema::dropIfExists('brand_contacts');
        Schema::dropIfExists('company_candidates');
        Schema::dropIfExists('discovery_batches');
        Schema::table('brands', fn (Blueprint $table) => $table->dropColumn('discovery_status'));
    }
};
