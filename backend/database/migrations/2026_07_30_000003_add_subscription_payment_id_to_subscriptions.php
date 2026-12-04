<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('subscriptions', function (Blueprint $table) {
            if (!Schema::hasColumn('subscriptions', 'subscription_payment_id')) {
                $table->foreignId('subscription_payment_id')
                    ->nullable()
                    ->after('created_by')
                    ->constrained('subscription_payments')
                    ->nullOnDelete();
            }
        });
    }

    public function down(): void
    {
        Schema::table('subscriptions', function (Blueprint $table) {
            if (Schema::hasColumn('subscriptions', 'subscription_payment_id')) {
                $table->dropForeign(['subscription_payment_id']);
                $table->dropColumn('subscription_payment_id');
            }
        });
    }
};
