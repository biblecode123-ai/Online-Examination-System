<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('affiliate_withdrawals', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('promoter_id');
            $table->string('transaction_reference')->unique();
            $table->decimal('amount', 14, 2);
            $table->decimal('fee', 10, 2)->default(0);
            $table->decimal('net_amount', 14, 2);
            $table->string('currency', 3)->default('ETB');
            $table->string('payment_method'); // telebirr, bank, cbe, manual
            $table->json('payment_details')->nullable();
            $table->string('status')->default('pending'); // pending, approved, rejected, paid
            $table->text('notes')->nullable();
            $table->text('admin_notes')->nullable();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->timestamp('rejected_at')->nullable();
            $table->timestamps();

            $table->foreign('promoter_id')->references('id')->on('affiliate_promoters')->cascadeOnDelete();
            $table->index(['promoter_id', 'status']);
            $table->index('status');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('affiliate_withdrawals');
    }
};
