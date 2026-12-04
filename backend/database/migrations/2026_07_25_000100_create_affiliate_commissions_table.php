<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('affiliate_commissions', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('promoter_id');
            $table->string('type'); // ad, premium, bonus, adjustment
            $table->uuid('source_id')->nullable(); // polymorphic reference to ad_revenues/premium_commissions
            $table->string('source_type')->nullable(); // AdRevenue, PremiumCommission
            $table->decimal('amount', 12, 2);
            $table->decimal('commission_rate', 5, 2)->default(0);
            $table->string('currency', 3)->default('ETB');
            $table->string('status')->default('pending'); // pending, approved, rejected, paid
            $table->text('description')->nullable();
            $table->text('admin_notes')->nullable();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->string('transaction_reference')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->foreign('promoter_id')->references('id')->on('affiliate_promoters')->cascadeOnDelete();
            $table->index(['promoter_id', 'status']);
            $table->index(['promoter_id', 'type']);
            $table->index('status');
            $table->index(['source_type', 'source_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('affiliate_commissions');
    }
};
