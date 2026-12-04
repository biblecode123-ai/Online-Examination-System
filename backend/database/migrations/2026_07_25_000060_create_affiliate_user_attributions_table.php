<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('affiliate_user_attributions', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignId('user_id')->unique()->constrained('users')->cascadeOnDelete();
            $table->uuid('promoter_id');
            $table->uuid('referral_link_id')->nullable();
            $table->string('attribution_model')->default('first_click'); // first_click, last_click
            $table->string('source')->nullable();
            $table->string('campaign')->nullable();
            $table->string('medium')->nullable();
            $table->json('attribution_data')->nullable();
            $table->timestamp('attributed_at');
            $table->boolean('is_permanent')->default(true); // never change after registration
            $table->timestamps();

            $table->foreign('promoter_id')->references('id')->on('affiliate_promoters')->cascadeOnDelete();
            $table->foreign('referral_link_id')->references('id')->on('affiliate_referral_links')->nullOnDelete();
            $table->index(['promoter_id', 'attributed_at']);
            $table->index('user_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('affiliate_user_attributions');
    }
};
