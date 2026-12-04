<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('affiliate_wallets', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('promoter_id')->unique();
            $table->decimal('pending_balance', 14, 2)->default(0);
            $table->decimal('approved_balance', 14, 2)->default(0);
            $table->decimal('paid_balance', 14, 2)->default(0);
            $table->decimal('withdrawable_balance', 14, 2)->default(0);
            $table->decimal('lifetime_earnings', 14, 2)->default(0);
            $table->decimal('lifetime_paid', 14, 2)->default(0);
            $table->string('currency', 3)->default('ETB');
            $table->timestamp('last_calculated_at')->nullable();
            $table->timestamps();

            $table->foreign('promoter_id')->references('id')->on('affiliate_promoters')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('affiliate_wallets');
    }
};
