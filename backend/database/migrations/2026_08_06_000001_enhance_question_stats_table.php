<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('question_stats', function (Blueprint $table) {
            if (!Schema::hasColumn('question_stats', 'average_time_seconds')) {
                $table->decimal('average_time_seconds', 8, 2)->default(0)->after('average_score');
            }
            if (!Schema::hasColumn('question_stats', 'total_time_seconds')) {
                $table->decimal('total_time_seconds', 12, 2)->default(0)->after('average_time_seconds');
            }
            if (!Schema::hasColumn('question_stats', 'difficulty_score')) {
                $table->decimal('difficulty_score', 5, 2)->default(0)->after('difficulty_index');
            }
            if (!Schema::hasColumn('question_stats', 'difficulty_level')) {
                $table->string('difficulty_level', 20)->default('medium')->after('difficulty_score');
            }
            if (!Schema::hasColumn('question_stats', 'confidence_score')) {
                $table->string('confidence_score', 10)->default('low')->after('difficulty_level');
            }
            if (!Schema::hasColumn('question_stats', 'hint_used_count')) {
                $table->unsignedInteger('hint_used_count')->default(0)->after('confidence_score');
            }
            if (!Schema::hasColumn('question_stats', 'ai_explanation_count')) {
                $table->unsignedInteger('ai_explanation_count')->default(0)->after('hint_used_count');
            }
            if (!Schema::hasColumn('question_stats', 'bookmark_count')) {
                $table->unsignedInteger('bookmark_count')->default(0)->after('ai_explanation_count');
            }
            if (!Schema::hasColumn('question_stats', 'report_count')) {
                $table->unsignedInteger('report_count')->default(0)->after('bookmark_count');
            }
            if (!Schema::hasColumn('question_stats', 'last_attempted_at')) {
                $table->timestamp('last_attempted_at')->nullable()->after('report_count');
            }
        });
    }

    public function down(): void
    {
        Schema::table('question_stats', function (Blueprint $table) {
            $columns = [
                'average_time_seconds', 'total_time_seconds', 'difficulty_score',
                'difficulty_level', 'confidence_score', 'hint_used_count',
                'ai_explanation_count', 'bookmark_count', 'report_count', 'last_attempted_at',
            ];
            foreach ($columns as $col) {
                if (Schema::hasColumn('question_stats', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};
