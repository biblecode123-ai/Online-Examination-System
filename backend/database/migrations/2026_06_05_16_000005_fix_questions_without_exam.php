<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('questions') || !Schema::hasTable('exams')) {
            return;
        }

        $defaultExam = DB::table('exams')
            ->where('is_active', true)
            ->orderBy('id')
            ->first();

        if (!$defaultExam) {
            $adminId = DB::table('users')->where('role', 'admin')->value('id');
            $categoryId = DB::table('exam_categories')->value('id');

            if (!$adminId || !$categoryId) {
                return;
            }

            $defaultExamId = DB::table('exams')->insertGetId([
                'exam_title' => 'Default Exam',
                'category_id' => $categoryId,
                'created_by' => $adminId,
                'total_time' => 60,
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        } else {
            $defaultExamId = $defaultExam->id;
        }

        DB::table('questions')
            ->whereNull('exam_id')
            ->update(['exam_id' => $defaultExamId]);
    }

    public function down(): void
    {
    }
};