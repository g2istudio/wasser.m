<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('replacement_filters', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('model_number')->nullable();
            $table->string('filter_type')->nullable();
            $table->decimal('lifetime_months', 5, 1)->nullable();
            $table->unsignedInteger('capacity_liters')->nullable();
            $table->decimal('price', 8, 2)->nullable();
            $table->string('currency', 3)->default('EUR');
            $table->string('source_url', 2048)->nullable();
            $table->string('origin', 16)->default('manual');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('replacement_filters');
    }
};
