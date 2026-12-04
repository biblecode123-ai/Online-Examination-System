<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Rename the existing points_ledger table to points_ledgers to match
     * Laravel's plural convention for the PointsLedger model.
     */
    public function up(): void
    {
        if (!Schema::hasTable('points_ledger')) {
            // Table doesn't exist — create it with the correct name
            Schema::create('points_ledgers', function (Blueprint $table) {
                $table->id();
                $table->foreignId('user_id')->constrained()->cascadeOnDelete();
                $table->integer('points')->default(0);
                $table->enum('source_type', [
                    'referral_register', 'referral_active', 'session_time',
                    'quiz_completion', 'chapter_completion', 'social_action',
                    'admin_adjustment', 'premium_unlock', 'reward_redemption',
                ])->default('admin_adjustment');
                $table->unsignedBigInteger('source_id')->nullable();
                $table->json('meta')->nullable();
                $table->timestamps();

                $table->index('user_id');
                $table->index('source_type');
                $table->index(['user_id', 'source_type']);
            });
            return;
        }

        // Rename existing table to plural
        Schema::rename('points_ledger', 'points_ledgers');
    }

    public function down(): void
    {
        if (Schema::hasTable('points_ledgers')) {
            Schema::rename('points_ledgers', 'points_ledger');
        }
    }
};
