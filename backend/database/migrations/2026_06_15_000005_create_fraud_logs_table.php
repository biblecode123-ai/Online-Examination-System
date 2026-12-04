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
        Schema::create('fraud_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->enum('fraud_type', [
                'duplicate_ip',
                'device_fingerprint_mismatch',
                'session_inactivity',
                'spam_action',
                'self_referral',
                'abnormal_activity',
                'multiple_accounts'
            ])->default('abnormal_activity');
            $table->enum('severity', ['low', 'medium', 'high', 'critical'])->default('medium');
            $table->json('details')->nullable();
            $table->integer('points_deducted')->default(0);
            $table->boolean('is_resolved')->default(false);
            $table->timestamps();
            
            $table->index('user_id');
            $table->index('fraud_type');
            $table->index('severity');
            $table->index('is_resolved');
            $table->index('created_at');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('fraud_logs');
    }
};
