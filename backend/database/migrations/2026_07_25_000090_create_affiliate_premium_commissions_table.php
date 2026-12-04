<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('affiliate_premium_commissions', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('subscription_payment_id')->constrained('subscription_payments')->cascadeOnDelete();
            $table->uuid('promoter_id');
            $table->decimal('premium_amount', 12, 2);
            $table->decimal('commission_rate', 5, 2); // from settings
            $table->decimal('commission_amount', 12, 2);
            $table->string('currency', 3)->default('ETB');
            $table->string('status')->default('pending'); // pending, approved, rejected, paid
            $table->timestamp('paid_at')->nullable();
            $table->timestamps();

            $table->foreign('promoter_id')->references('id')->on('affiliate_promoters')->cascadeOnDelete();
            $table->unique('subscription_payment_id');
            $table->index(['promoter_id', 'status']);
            $table->index('status');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('affiliate_premium_commissions');
    }
};
