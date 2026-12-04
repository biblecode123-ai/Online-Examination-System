<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * FCM registration token per user.
 *
 * One column per user (not a devices table) keeps push targeting identical to
 * the existing SendNotificationJob behaviour, which already reads
 * $user->device_token. A device that signs in later simply overwrites the
 * token, which is the intended "one device, latest token" behaviour.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            if (! Schema::hasColumn('users', 'device_token')) {
                $table->string('device_token')->nullable();
                $table->index('device_token');
            }
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            if (Schema::hasColumn('users', 'device_token')) {
                $table->dropIndex(['device_token']);
                $table->dropColumn('device_token');
            }
        });
    }
};
