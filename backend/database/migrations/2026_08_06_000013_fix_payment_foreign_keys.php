<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // 1. Change plan_id FK in subscription_payments to RESTRICT
        Schema::table('subscription_payments', function (Blueprint $table) {
            $table->dropForeign(['plan_id']);
            $table->foreign('plan_id')->references('id')->on('plans')->restrictOnUpdate()->restrictOnDelete();
        });

        // 2. Link subscription_payments to payments table
        Schema::table('subscription_payments', function (Blueprint $table) {
            $table->foreignId('payment_gateway_id')
                ->nullable()
                ->after('plan_id')
                ->constrained('payments')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        // Rollback linking
        Schema::table('subscription_payments', function (Blueprint $table) {
            $table->dropForeign(['payment_gateway_id']);
            $table->dropColumn('payment_gateway_id');
        });

        // Rollback plan_id FK to original CASCADE
        Schema::table('subscription_payments', function (Blueprint $table) {
            $table->dropForeign(['plan_id']);
            $table->foreign('plan_id')->references('id')->on('plans')->cascadeOnDelete();
        });
    }
};
