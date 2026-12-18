<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Where the import agent looks for product data, and how often.
        Schema::create('crawl_sources', function (Blueprint $table) {
            $table->id();
            $table->foreignId('brand_id')->nullable()->constrained()->nullOnDelete();
            $table->string('name');
            $table->string('kind', 20)->default('domain'); // domain|sitemap|feed|product_url|search
            $table->string('url', 2048)->nullable();
            $table->unsignedInteger('frequency_hours')->default(168);
            $table->unsignedTinyInteger('priority')->default(5);
            $table->boolean('active')->default(true);
            $table->timestamp('last_run_at')->nullable();
            $table->timestamp('next_run_at')->nullable()->index();
            $table->string('last_status', 20)->nullable();
            $table->text('last_message')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('crawl_jobs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('crawl_source_id')->nullable()->constrained()->nullOnDelete();
            $table->string('status', 20)->default('queued')->index(); // queued|running|done|failed
            $table->json('command');
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->json('stats')->nullable();
            $table->longText('log')->nullable();
            $table->timestamps();
        });

        // Agent changes to published products wait here with a diff.
        Schema::create('product_drafts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->foreignId('import_request_id')->nullable()->constrained()->nullOnDelete();
            $table->json('changes'); // field => [old, new]
            $table->json('proposed'); // new values for the changed fields
            $table->string('status', 20)->default('pending')->index(); // pending|applied|rejected
            $table->timestamp('decided_at')->nullable();
            $table->timestamps();
        });

        Schema::create('price_history', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->decimal('price', 10, 2);
            $table->string('currency', 3)->default('EUR');
            $table->string('source', 20)->default('manual');
            $table->timestamp('recorded_at')->index();
        });

        Schema::create('price_alerts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->string('email');
            $table->decimal('target_price', 10, 2)->nullable();
            $table->decimal('price_at_signup', 10, 2)->nullable();
            $table->string('locale', 2)->default('de');
            $table->string('token', 64)->unique();
            $table->timestamp('confirmed_at')->nullable();
            $table->timestamp('notified_at')->nullable();
            $table->timestamps();
            $table->unique(['product_id', 'email']);
        });
    }

    public function down(): void
    {
        foreach (['price_alerts', 'price_history', 'product_drafts', 'crawl_jobs', 'crawl_sources'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
