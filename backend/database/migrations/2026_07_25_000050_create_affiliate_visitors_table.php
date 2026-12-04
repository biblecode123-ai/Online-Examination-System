<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('affiliate_visitors', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('visitor_id')->unique(); // anonymous fingerprint
            $table->uuid('promoter_id')->nullable();
            $table->uuid('referral_link_id')->nullable();
            $table->string('session_id')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->string('country')->nullable();
            $table->string('device_type')->nullable();
            $table->string('browser')->nullable();
            $table->string('platform')->nullable();
            $table->integer('visit_count')->default(1);
            $table->integer('page_views')->default(0);
            $table->integer('study_minutes')->default(0);
            $table->timestamp('first_visit_at')->nullable();
            $table->timestamp('last_visit_at')->nullable();
            $table->boolean('is_registered')->default(false);
            $table->foreignId('registered_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('registered_at')->nullable();
            $table->timestamps();

            $table->foreign('promoter_id')->references('id')->on('affiliate_promoters')->nullOnDelete();
            $table->foreign('referral_link_id')->references('id')->on('affiliate_referral_links')->nullOnDelete();
            $table->index(['promoter_id', 'last_visit_at']);
            $table->index('registered_user_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('affiliate_visitors');
    }
};
