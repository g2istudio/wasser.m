<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('brands', function (Blueprint $table) {
            $table->id();
            $table->string('slug')->unique();
            $table->string('name');
            $table->string('country')->nullable();
            $table->unsignedSmallInteger('founded')->nullable();
            $table->string('website')->nullable();
            $table->string('group')->nullable();
            $table->text('description_de')->nullable();
            $table->text('description_en')->nullable();
            $table->decimal('rating', 3, 2)->nullable();
            $table->string('logo')->nullable();
            $table->json('extra')->nullable();
            $table->timestamps();
        });

        Schema::create('categories', function (Blueprint $table) {
            $table->id();
            $table->string('slug')->unique();
            $table->string('name_de');
            $table->string('name_en');
            $table->string('icon', 16)->nullable();
            $table->timestamps();
        });

        Schema::create('products', function (Blueprint $table) {
            $table->id();
            $table->string('slug')->unique();
            $table->string('legacy_id')->nullable()->index();
            $table->foreignId('brand_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('category_id')->nullable()->constrained()->nullOnDelete();
            $table->string('brand_name');
            $table->string('category_label')->nullable()->index();
            $table->string('name');
            $table->text('summary')->nullable();
            $table->decimal('price', 10, 2)->nullable();
            $table->string('currency', 3)->default('EUR');
            $table->decimal('rating', 3, 2)->nullable();
            $table->unsignedInteger('reviews_count')->default(0);
            $table->string('image', 1024)->nullable();
            $table->boolean('featured')->default(false)->index();
            $table->string('source_url', 2048)->nullable();
            $table->json('specs')->nullable();
            $table->json('extra')->nullable();
            $table->string('status', 20)->default('published')->index();
            $table->timestamps();
        });

        Schema::create('reviews', function (Blueprint $table) {
            $table->id();
            $table->string('legacy_id')->nullable()->unique();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->string('author');
            $table->string('country', 8)->nullable();
            $table->unsignedTinyInteger('rating');
            $table->string('title')->nullable();
            $table->text('body')->nullable();
            $table->unsignedInteger('helpful')->default(0);
            $table->boolean('verified')->default(false);
            $table->string('status', 20)->default('pending')->index();
            $table->string('ip_hash', 64)->nullable();
            $table->timestamps();
        });

        Schema::create('review_votes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('review_id')->constrained()->cascadeOnDelete();
            $table->string('voter_hash', 64);
            $table->timestamps();
            $table->unique(['review_id', 'voter_hash']);
        });

        // Every public URL of the site. Imported legacy pages keep their exact
        // markup and SEO head; new pages can be rendered from templates.
        Schema::create('pages', function (Blueprint $table) {
            $table->id();
            $table->string('path')->unique();
            $table->string('locale', 2)->default('de');
            $table->string('type', 32)->index();
            $table->string('title')->nullable();
            $table->text('description')->nullable();
            $table->longText('head_html')->nullable();
            $table->json('stylesheets')->nullable();
            $table->string('body_attrs')->nullable();
            $table->string('topbar_tagline')->nullable();
            $table->longText('main_html')->nullable();
            $table->longText('tail_html')->nullable();
            $table->longText('raw_html')->nullable();
            $table->boolean('in_sitemap')->default(true);
            $table->date('lastmod')->nullable();
            $table->nullableMorphs('pageable');
            $table->timestamps();
        });

        Schema::create('redirects', function (Blueprint $table) {
            $table->id();
            $table->string('from_path')->unique();
            $table->string('to_path');
            $table->unsignedSmallInteger('status')->default(301);
            $table->timestamps();
        });

        // Signed requests from the Python import agent (idempotency + replay guard).
        Schema::create('import_requests', function (Blueprint $table) {
            $table->id();
            $table->string('idempotency_key')->unique();
            $table->string('nonce')->unique();
            $table->string('canonical_product_id')->nullable();
            $table->string('card_version')->nullable();
            $table->foreignId('product_id')->nullable()->constrained()->nullOnDelete();
            $table->json('payload');
            $table->json('response')->nullable();
            $table->unsignedSmallInteger('response_status')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['import_requests', 'redirects', 'pages', 'review_votes', 'reviews', 'products', 'categories', 'brands'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
