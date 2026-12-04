<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('course_department', function (Blueprint $table) {
            $table->id();
            $table->foreignId('course_id')->constrained()->cascadeOnDelete();
            $table->foreignId('department_id')->constrained()->cascadeOnDelete();
            $table->timestamps();
            $table->unique(['course_id', 'department_id']);
        });

        // Migrate existing department_id from courses table into pivot
        DB::table('courses')
            ->whereNotNull('department_id')
            ->orderBy('id')
            ->each(function (object $course) {
                DB::table('course_department')->insert([
                    'course_id'    => $course->id,
                    'department_id' => $course->department_id,
                    'created_at'   => now(),
                    'updated_at'   => now(),
                ]);
            });

        // Drop the column from courses
        Schema::table('courses', function (Blueprint $table) {
            $table->dropForeign(['department_id']);
            $table->dropColumn('department_id');
        });
    }

    public function down(): void
    {
        Schema::table('courses', function (Blueprint $table) {
            $table->foreignId('department_id')->nullable()->constrained()->nullOnDelete();
        });

        // Migrate back: assign first department if multiple exist
        DB::table('courses')
            ->orderBy('id')
            ->each(function (object $course) {
                $pivot = DB::table('course_department')
                    ->where('course_id', $course->id)
                    ->first();
                if ($pivot) {
                    DB::table('courses')
                        ->where('id', $course->id)
                        ->update(['department_id' => $pivot->department_id]);
                }
            });

        Schema::dropIfExists('course_department');
    }
};
