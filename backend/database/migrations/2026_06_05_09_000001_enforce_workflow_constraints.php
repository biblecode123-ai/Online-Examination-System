<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        // 1. Cleanup orphaned questions
        // If exam_id column exists, delete questions with null exam_id
        if (Schema::hasColumn("questions", "exam_id")) {
            DB::table("questions")->whereNull("exam_id")->delete();
        }

        // 2. Adjust Questions table constraints
        // Use raw SQL on MySQL to avoid Doctrine DBAL enum type issues
        if (\Illuminate\Support\Facades\DB::connection()->getDriverName() === 'mysql') {
            \DB::statement("ALTER TABLE questions MODIFY COLUMN exam_id BIGINT UNSIGNED NOT NULL");
        } else {
            Schema::table("questions", function (Blueprint $table) {
                $table->unsignedBigInteger("exam_id")->nullable(false)->change();
            });
        }

        // 3. Adjust Exam Attempts table
        Schema::table("exam_attempts", function (Blueprint $table) {
            // Delete attempts without a student to ensure migration succeeds
            DB::table("exam_attempts")->whereNull("student_id")->delete();
        });
        if (\Illuminate\Support\Facades\DB::connection()->getDriverName() === 'mysql') {
            // Use raw SQL on MySQL to avoid Doctrine DBAL enum type issues
            \DB::statement("ALTER TABLE exam_attempts MODIFY COLUMN student_id BIGINT UNSIGNED NOT NULL");
        } else {
            Schema::table("exam_attempts", function (Blueprint $table) {
                $table->unsignedBigInteger("student_id")->nullable(false)->change();
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (\Illuminate\Support\Facades\DB::connection()->getDriverName() === 'mysql') {
            \DB::statement("ALTER TABLE questions MODIFY COLUMN exam_id BIGINT UNSIGNED NULL");
            \DB::statement("ALTER TABLE exam_attempts MODIFY COLUMN student_id BIGINT UNSIGNED NULL");
        } else {
            Schema::table("questions", function (Blueprint $table) {
                $table->unsignedBigInteger("exam_id")->nullable()->change();
            });
            Schema::table("exam_attempts", function (Blueprint $table) {
                $table->unsignedBigInteger("student_id")->nullable()->change();
            });
        }
    }
};
