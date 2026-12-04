<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Leagues are admin-created competition groups (e.g. "Science League").
 * Add the human-readable description used by the CMS; the League has no
 * active start/end interval by design — availability is owned by each Quiz.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('leagues') && ! Schema::hasColumn('leagues', 'description')) {
            Schema::table('leagues', function (Blueprint $table) {
                $table->text('description')->nullable()->after('name');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('leagues') && Schema::hasColumn('leagues', 'description')) {
            Schema::table('leagues', function (Blueprint $table) {
                $table->dropColumn('description');
            });
        }
    }
};
