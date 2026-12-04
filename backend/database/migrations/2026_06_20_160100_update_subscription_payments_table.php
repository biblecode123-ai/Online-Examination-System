<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        if (Schema::hasTable('subscription_payments')) {
            Schema::table('subscription_payments', function (Blueprint $table) {
                if (!Schema::hasColumn('subscription_payments', 'payment_method')) {
                    $table->string('payment_method')->nullable()->after('screenshot');
                }
                if (!Schema::hasColumn('subscription_payments', 'approved_at')) {
                    $table->timestamp('approved_at')->nullable()->after('status');
                }
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (Schema::hasTable('subscription_payments')) {
            Schema::table('subscription_payments', function (Blueprint $table) {
                $drop = [];
                if (Schema::hasColumn('subscription_payments', 'payment_method')) $drop[] = 'payment_method';
                if (Schema::hasColumn('subscription_payments', 'approved_at')) $drop[] = 'approved_at';
                if ($drop) $table->dropColumn($drop);
            });
        }
    }
};
