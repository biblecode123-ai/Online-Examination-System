<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        // MCQ answers are stored in question_options.is_correct, not questions.answer
        DB::table('questions')
            ->whereIn('question_type', ['multiple_choice', 'mcq'])
            ->whereNotNull('answer')
            ->update(['answer' => null]);
    }

    public function down(): void
    {
        // Cannot restore because original answers are lost
    }
};
