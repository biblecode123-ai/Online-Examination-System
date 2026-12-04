<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The CMS departments page collects an optional description, but the
 * departments table never had the column — writes were silently dropped.
 * Add it so the field actually persists.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('departments') && !Schema::hasColumn('departments', 'description')) {
            Schema::table('departments', function (Blueprint $table) {
                $table->text('description')->nullable()->after('name');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('departments') && Schema::hasColumn('departments', 'description')) {
            Schema::table('departments', function (Blueprint $table) {
                $table->dropColumn('description');
            });
        }
    }
};
