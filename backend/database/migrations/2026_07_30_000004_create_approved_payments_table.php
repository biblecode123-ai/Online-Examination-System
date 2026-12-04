<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * The approved_payments table is the SINGLE SOURCE OF TRUTH for revenue
     * calculations. Records are created ONLY when a payment request is approved.
     * This table is never read for pending, rejected, or re-upload-requested payments.
     *
     * Revenue metrics (daily, weekly, monthly, lifetime, MRR) must read from this table.
     */
    public function up(): void
    {
        Schema::create('approved_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('payment_request_id')
                ->constrained('subscription_payments')
                ->cascadeOnDelete()
                ->comment('The original payment request that was approved');
            $table->foreignId('user_id')
                ->constrained('users')
                ->cascadeOnDelete()
                ->comment('The student who paid');
            $table->foreignId('subscription_id')
                ->nullable()
                ->constrained('subscriptions')
                ->nullOnDelete()
                ->comment('The subscription created from this approval');
            $table->foreignId('plan_id')
                ->nullable()
                ->constrained('plans')
                ->nullOnDelete()
                ->comment('The plan the student purchased');
            $table->decimal('amount', 10, 2)->default(0)
                ->comment('The exact amount approved (from payment request, not plan price)');
            $table->string('payment_method', 100)->nullable()
                ->comment('Telebirr, CBE Birr, etc.');
            $table->string('transaction_id', 255)->nullable()
                ->comment('Student-provided transaction reference');
            $table->foreignId('approved_by')
                ->constrained('users')
                ->cascadeOnDelete()
                ->comment('The admin who approved this payment');
            $table->timestamp('approved_at')->useCurrent()
                ->comment('When the payment was approved');

            // Denormalized fields for fast BI queries (avoid joins on every revenue query)
            $table->string('plan_name', 255)->nullable()
                ->comment('Snapshot of the plan name at time of approval');
            $table->decimal('plan_price', 10, 2)->default(0)
                ->comment('Snapshot of the plan price at time of approval');

            $table->timestamps();

            // Index for revenue aggregation queries
            $table->index('approved_at', 'idx_approved_payments_approved_at');
            $table->index(['approved_at', 'plan_id'], 'idx_approved_payments_date_plan');
            $table->index('payment_request_id', 'idx_approved_payments_request_id');
            $table->index('user_id', 'idx_approved_payments_user_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('approved_payments');
    }
};
