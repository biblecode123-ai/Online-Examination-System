<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Backfill audience values from the legacy Free/Premium model while
     * preserving existing behavior:
     *
     *   exams:
     *     - is_premium = true  → audience = premium
     *     - is_premium = false → audience = public
     *
     *   study_materials:
     *     - had no premium concept (no is_premium column) → audience = public
     *       so every previously-public short note stays public.
     */
    public function up()
    {
        // Migrate existing exams
        \Illuminate\Support\Facades\DB::table('exams')->where('is_premium', true)->update(['audience' => 'premium']);
        \Illuminate\Support\Facades\DB::table('exams')->where('is_premium', false)->update(['audience' => 'public']);

        // Migrate existing study materials — all were public before audience existed
        if (\Illuminate\Support\Facades\Schema::hasColumn('study_materials', 'audience')) {
            \Illuminate\Support\Facades\DB::table('study_materials')->whereNull('audience')->update(['audience' => 'public']);
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down()
    {
        // No strict reverse needed; the drop column in the previous migrations handles it.
    }
};
