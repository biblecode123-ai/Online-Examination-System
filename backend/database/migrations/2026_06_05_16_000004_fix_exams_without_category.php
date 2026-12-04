<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('exams') || !Schema::hasTable('exam_categories')) {
            return;
        }

        $defaultCategory = DB::table('exam_categories')
            ->where('slug', 'quiz')
            ->first();

        if (!$defaultCategory) {
            $defaultCategory = DB::table('exam_categories')
                ->orderBy('id')
                ->first();
        }

        if ($defaultCategory) {
            DB::table('exams')
                ->whereNull('category_id')
                ->update(['category_id' => $defaultCategory->id]);
        }
    }

    public function down(): void
    {
    }
};