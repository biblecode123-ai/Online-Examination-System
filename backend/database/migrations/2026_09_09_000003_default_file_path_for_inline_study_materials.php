<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * study_materials gained inline-content support (content column, URL-only
 * materials) but file_path remained NOT NULL with no default, so any
 * content-only creation that bypasses the upload handler fails with
 * "Field 'file_path' doesn't have a default value" (ProtectedShortNoteTest).
 *
 * An empty string already means "no file" to every consumer (the download
 * path checks Storage::exists() and the destroy() cleanup no-ops on it), so
 * a default of '' preserves all existing semantics while letting inline
 * materials insert cleanly. Guarded + driver-aware like the other 09_09
 * migrations.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() === 'sqlite') {
            return;
        }

        if (! Schema::hasColumn('study_materials', 'file_path')) {
            return;
        }

        DB::statement(
            "ALTER TABLE study_materials MODIFY file_path VARCHAR(191) NOT NULL DEFAULT ''"
        );
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'sqlite' || ! Schema::hasColumn('study_materials', 'file_path')) {
            return;
        }

        DB::statement(
            'ALTER TABLE study_materials MODIFY file_path VARCHAR(191) NOT NULL'
        );
    }
};
