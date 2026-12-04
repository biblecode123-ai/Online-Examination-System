<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('subscription_payments', function (Blueprint $table) {
            $table->foreignId('payment_account_id')->nullable()->after('plan_price')->constrained('payment_accounts')->nullOnDelete();
            $table->text('admin_note')->nullable()->after('notes');
            $table->timestamp('receipt_uploaded_at')->nullable()->after('approved_at');
        });

        // Modify the status enum to add 're_upload_requested'
        DB::statement("ALTER TABLE subscription_payments MODIFY COLUMN status ENUM('pending','approved','rejected','re_upload_requested') DEFAULT 'pending'");
    }

    public function down(): void
    {
        Schema::table('subscription_payments', function (Blueprint $table) {
            $table->dropForeign(['payment_account_id']);
            $table->dropColumn(['payment_account_id', 'admin_note', 'receipt_uploaded_at']);
        });

        DB::statement("ALTER TABLE subscription_payments MODIFY COLUMN status ENUM('pending','approved','rejected') DEFAULT 'pending'");
    }
};
