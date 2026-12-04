<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        // 1. Add completed_at to exam_attempts if missing
        if (!Schema::hasColumn('exam_attempts', 'completed_at')) {
            Schema::table('exam_attempts', function (Blueprint $table) {
                $table->timestamp('completed_at')->nullable()->after('end_time');
            });
        }

        // 2. Copy data from user_exam_attempts into exam_attempts
        // Only for attempts that don't already have a matching exam_attempts row
        if (Schema::hasTable('user_exam_attempts')) {
            $rows = DB::table('user_exam_attempts as uea')
                ->leftJoin('exam_attempts as ea', function ($join) {
                    $join->on('ea.user_id', '=', 'uea.user_id')
                         ->on('ea.exam_id', '=', 'uea.exam_id');
                })
                ->whereNull('ea.id')
                ->select('uea.user_id', 'uea.exam_id', 'uea.attempted_at', 'uea.completed', 'uea.completed_at', 'uea.created_at', 'uea.updated_at')
                ->get();

            foreach ($rows as $row) {
                DB::table('exam_attempts')->insert([
                    'user_id' => $row->user_id,
                    'exam_id' => $row->exam_id,
                    'start_time' => $row->attempted_at,
                    'completed_at' => $row->completed_at,
                    'status' => $row->completed ? 'completed' : 'started',
                    'created_at' => $row->created_at,
                    'updated_at' => $row->updated_at,
                ]);
            }

            // 3. Drop user_exam_attempts table
            Schema::dropIfExists('user_exam_attempts');
        }
    }

    public function down(): void
    {
        // Recreate the table
        if (!Schema::hasTable('user_exam_attempts')) {
            Schema::create('user_exam_attempts', function (Blueprint $table) {
                $table->id();
                $table->foreignId('user_id')->constrained()->cascadeOnDelete();
                $table->foreignId('exam_id')->constrained()->cascadeOnDelete();
                $table->timestamp('attempted_at')->useCurrent();
                $table->boolean('completed')->default(false);
                $table->timestamp('completed_at')->nullable();
                $table->timestamps();
                $table->unique(['user_id', 'exam_id']);
            });
        }

        // Remove completed_at from exam_attempts
        if (Schema::hasColumn('exam_attempts', 'completed_at')) {
            Schema::table('exam_attempts', function (Blueprint $table) {
                $table->dropColumn('completed_at');
            });
        }
    }
};
