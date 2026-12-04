<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('affiliate_fraud_logs', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('promoter_id')->nullable();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('type'); // duplicate_ip, vpn, disposable_email, self_referral, multiple_accounts, rapid_registration
            $table->string('severity')->default('medium'); // low, medium, high, critical
            $table->text('description');
            $table->json('evidence')->nullable(); // IP addresses, emails, device info
            $table->decimal('risk_score', 5, 2)->default(0);
            $table->string('status')->default('open'); // open, investigating, resolved, false_positive
            $table->text('resolution_notes')->nullable();
            $table->foreignId('resolved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('resolved_at')->nullable();
            $table->timestamps();

            $table->foreign('promoter_id')->references('id')->on('affiliate_promoters')->nullOnDelete();
            $table->index(['promoter_id', 'status']);
            $table->index(['type', 'status']);
            $table->index('severity');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('affiliate_fraud_logs');
    }
};
