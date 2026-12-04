<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Anti-rotation hardening for the guest 10-question budget:
     *
     *  - `fingerprint` = hash(IP + User-Agent) of the device that minted the
     *    budget. A cookieless / fabricated-cookie request is chained to the
     *    most recent budget with the same fingerprint inside the configured
     *    window, so rotating the `ofijan_guest_id` cookie can no longer mint
     *    a fresh budget.
     *  - `ip_address` powers the per-IP quota on NEW budget creation (a
     *    backstop against User-Agent rotation). Only first-time cookieless
     *    visits count; signed-cookie holders are never affected, so users
     *    behind a campus NAT keep their own budgets.
     */
    public function up(): void
    {
        if (! Schema::hasTable('guest_usage')) {
            return;
        }

        Schema::table('guest_usage', function (Blueprint $table) {
            if (! Schema::hasColumn('guest_usage', 'fingerprint')) {
                $table->string('fingerprint', 64)->nullable()->after('guest_id');
                $table->index('fingerprint', 'guest_usage_fingerprint_index');
            }

            if (! Schema::hasColumn('guest_usage', 'ip_address')) {
                $table->string('ip_address', 45)->nullable()->after('fingerprint');
                $table->index(['ip_address', 'created_at'], 'guest_usage_ip_created_index');
            }
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('guest_usage')) {
            return;
        }

        Schema::table('guest_usage', function (Blueprint $table) {
            if (Schema::hasColumn('guest_usage', 'fingerprint')) {
                $table->dropIndex('guest_usage_fingerprint_index');
                $table->dropColumn('fingerprint');
            }
            if (Schema::hasColumn('guest_usage', 'ip_address')) {
                $table->dropIndex('guest_usage_ip_created_index');
                $table->dropColumn('ip_address');
            }
        });
    }
};
