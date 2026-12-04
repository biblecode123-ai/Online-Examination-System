<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('subscription_payments', function (Blueprint $table) {
            // When the student made the payment (may differ from submission date)
            if (!Schema::hasColumn('subscription_payments', 'payment_date')) {
                $table->date('payment_date')->nullable()->after('receipt_uploaded_at');
            }

            // Structured rejection reason for admin to select
            if (!Schema::hasColumn('subscription_payments', 'rejection_reason')) {
                $table->string('rejection_reason')->nullable()->after('payment_date')
                    ->comment('fake_receipt|incorrect_amount|duplicate_transaction|payment_not_found|other');
            }

            // Preserve old screenshot on re-upload for audit
            if (!Schema::hasColumn('subscription_payments', 'previous_screenshot')) {
                $table->string('previous_screenshot')->nullable()->after('rejection_reason');
            }
        });
    }

    public function down(): void
    {
        Schema::table('subscription_payments', function (Blueprint $table) {
            $columns = [];
            foreach (['payment_date', 'rejection_reason', 'previous_screenshot'] as $col) {
                if (Schema::hasColumn('subscription_payments', $col)) {
                    $columns[] = $col;
                }
            }
            if ($columns) {
                $table->dropColumn($columns);
            }
        });
    }
};
