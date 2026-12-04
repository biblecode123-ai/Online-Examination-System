<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('subscription_payments', function (Blueprint $table) {
            if (!Schema::hasColumn('subscription_payments', 'plan_name')) {
                $table->string('plan_name', 255)->nullable()->after('plan_id');
            }
            if (!Schema::hasColumn('subscription_payments', 'plan_price')) {
                $table->decimal('plan_price', 10, 2)->nullable()->after('plan_name');
            }
        });
    }

    public function down(): void
    {
        Schema::table('subscription_payments', function (Blueprint $table) {
            $table->dropColumn(['plan_name', 'plan_price']);
        });
    }
};
