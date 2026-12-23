<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Accounts for brand representatives (/brand-portal) and what they changed. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('brand_members', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('brand_id')->nullable()->constrained()->cascadeOnDelete(); // null: brand not in the catalogue yet
            $table->string('brand_name'); // as requested
            $table->string('website')->nullable();
            $table->string('role', 120)->nullable();
            $table->text('message')->nullable();
            $table->string('status', 16)->default('pending')->index(); // pending|approved|rejected
            $table->timestamp('decided_at')->nullable();
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
        Schema::table('products', function (Blueprint $table) {
            $table->json('brand_fields')->nullable(); // fields maintained by the brand: imports leave them alone
            $table->text('review_note')->nullable(); // why the admin sent a submitted product back
        });
        Schema::table('brands', function (Blueprint $table) {
            $table->timestamp('portal_edited_at')->nullable(); // profile maintained by the brand
        });
        Schema::table('product_drafts', function (Blueprint $table) {
            $table->string('source', 16)->default('agent')->index(); // agent|brand
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('product_drafts', function (Blueprint $table) {
            $table->dropConstrainedForeignId('user_id');
            $table->dropIndex(['source']);
            $table->dropColumn('source');
        });
        Schema::table('brands', fn (Blueprint $table) => $table->dropColumn('portal_edited_at'));
        Schema::table('products', fn (Blueprint $table) => $table->dropColumn(['brand_fields', 'review_note']));
        Schema::dropIfExists('brand_members');
    }
};
