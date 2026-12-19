<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Data requests to manufacturers by e-mail. */
    public function up(): void
    {
        Schema::table('brands', function (Blueprint $table) {
            $table->string('contact_email')->nullable()->after('website');
            $table->string('contact_source', 2048)->nullable()->after('contact_email');
            $table->boolean('outreach_opt_out')->default(false)->after('contact_source');
        });

        Schema::create('outreach_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('brand_id')->constrained()->cascadeOnDelete();
            $table->foreignId('parent_id')->nullable()->constrained('outreach_messages')->nullOnDelete(); // reminder -> initial
            $table->string('kind', 20)->default('initial'); // initial|reminder
            $table->string('to_email');
            $table->string('locale', 2)->default('de');
            $table->string('subject');
            $table->text('body');
            $table->json('missing')->nullable(); // product slug => [field labels]
            $table->string('status', 20)->default('draft')->index(); // draft|approved|sent|replied|failed|cancelled
            $table->string('message_id')->nullable()->index();
            $table->timestamp('sent_at')->nullable();
            $table->timestamp('replied_at')->nullable();
            $table->text('reply_excerpt')->nullable();
            $table->text('error')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('outreach_messages');
        Schema::table('brands', function (Blueprint $table) {
            $table->dropColumn(['contact_email', 'contact_source', 'outreach_opt_out']);
        });
    }
};
