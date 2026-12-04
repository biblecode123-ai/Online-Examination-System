<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('affiliate_clicks', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('referral_link_id');
            $table->uuid('promoter_id');
            $table->string('visitor_id')->nullable(); // anonymous visitor fingerprint
            $table->string('session_id')->nullable();
            $table->string('device_type')->nullable(); // mobile, desktop, tablet
            $table->string('browser')->nullable();
            $table->string('browser_version')->nullable();
            $table->string('platform')->nullable(); // os
            $table->string('country')->nullable();
            $table->string('city')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->string('landing_page')->nullable();
            $table->text('referrer_url')->nullable();
            $table->string('user_agent')->nullable();
            $table->json('utm_params')->nullable();
            $table->boolean('is_unique')->default(true);
            $table->boolean('is_converted')->default(false);
            $table->timestamp('clicked_at')->useCurrent();
            $table->timestamps();

            $table->foreign('referral_link_id')->references('id')->on('affiliate_referral_links')->cascadeOnDelete();
            $table->foreign('promoter_id')->references('id')->on('affiliate_promoters')->cascadeOnDelete();
            $table->index(['promoter_id', 'clicked_at']);
            $table->index(['referral_link_id', 'clicked_at']);
            $table->index('visitor_id');
            $table->index('ip_address');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('affiliate_clicks');
    }
};
