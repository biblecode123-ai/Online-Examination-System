<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('points_ledger', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->integer('points')->default(0);
            $table->enum('source_type', [
                'referral_register',
                'referral_active',
                'session_time',
                'quiz_completion',
                'chapter_completion',
                'social_action',
                'admin_adjustment',
                'premium_unlock',
                'reward_redemption'
            ])->default('admin_adjustment');
            $table->unsignedBigInteger('source_id')->nullable();
            $table->json('meta')->nullable();
            $table->timestamps();
            
            $table->index('user_id');
            $table->index('source_type');
            $table->index('created_at');
            $table->index(['user_id', 'source_type']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('points_ledger');
    }
};
