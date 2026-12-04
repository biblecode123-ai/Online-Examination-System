<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('subscription_payments', function (Blueprint $table) {
            if (!Schema::hasColumn('subscription_payments', 'transaction_id')) {
                $table->string('transaction_id')->nullable()->unique();
            }
            if (!Schema::hasColumn('subscription_payments', 'payment_method')) {
                $table->string('payment_method')->nullable();
            }
            if (!Schema::hasColumn('subscription_payments', 'notes')) {
                $table->text('notes')->nullable();
            }
        });
    }

    public function down(): void
    {
        Schema::table('subscription_payments', function (Blueprint $table) {
            $drop = [];
            if (Schema::hasColumn('subscription_payments', 'transaction_id')) $drop[] = 'transaction_id';
            if (Schema::hasColumn('subscription_payments', 'payment_method')) $drop[] = 'payment_method';
            if (Schema::hasColumn('subscription_payments', 'notes')) $drop[] = 'notes';
            if ($drop) $table->dropColumn($drop);
        });
    }
};
