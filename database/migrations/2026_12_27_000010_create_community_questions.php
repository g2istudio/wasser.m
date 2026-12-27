<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Questions and answers of /community; both appear only after the admin approved them. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('community_questions', function (Blueprint $table) {
            $table->id();
            $table->string('slug')->unique();
            $table->foreignId('product_id')->nullable()->constrained()->nullOnDelete();
            $table->string('title', 160);
            $table->text('body')->nullable();
            $table->string('author', 60)->nullable();
            $table->string('locale', 2)->default('de');
            $table->string('status', 20)->default('pending')->index();
            $table->string('ip_hash', 64)->nullable();
            $table->timestamps();
        });
        Schema::create('community_answers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('community_question_id')->constrained()->cascadeOnDelete();
            $table->text('body');
            $table->string('author', 60)->nullable();
            $table->boolean('editorial')->default(false); // written by us
            $table->string('status', 20)->default('pending')->index();
            $table->string('ip_hash', 64)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('community_answers');
        Schema::dropIfExists('community_questions');
    }
};
