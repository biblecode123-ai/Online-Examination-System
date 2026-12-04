<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class AuditOrphanedQuestions extends Command
{
    protected $signature = 'audit:questions-orphaned {--json : Output as JSON}';
    protected $description = 'List questions that have no exam_questions pivot row (orphaned from every exam)';

    public function handle(): int
    {
        $orphaned = DB::table('questions')
            ->leftJoin('exam_questions', 'questions.id', '=', 'exam_questions.question_id')
            ->whereNull('exam_questions.id')
            ->select(
                'questions.id',
                'questions.question_text',
                'questions.question_type',
                'questions.course_id',
                'questions.topic_id',
                DB::raw('LEFT(questions.question_text, 80) as preview')
            )
            ->orderBy('questions.id')
            ->get();

        $total = $orphaned->count();

        if ($this->option('json')) {
            $this->line(json_encode([
                'orphaned_count' => $total,
                'questions' => $orphaned->toArray(),
            ]));
            return self::SUCCESS;
        }

        if ($total === 0) {
            $this->info('✓ All questions belong to at least one exam — no orphans found.');
            return self::SUCCESS;
        }

        $this->warn("⚠ {$total} question(s) have NO exam_questions pivot row:\n");

        $this->table(
            ['ID', 'Type', 'Course', 'Topic', 'Preview'],
            $orphaned->map(fn($q) => [
                $q->id,
                $q->question_type ?? '?',
                $q->course_id ?? '—',
                $q->topic_id ?? '—',
                $q->preview,
            ])
        );

        // Summarise by department (via course → departments)
        $byCourse = $orphaned->groupBy('course_id')->map->count();
        $this->line("\nBy course_id:");
        foreach ($byCourse->sortDesc() as $courseId => $count) {
            $courseName = DB::table('courses')->where('id', $courseId)->value('name') ?? 'unknown';
            $this->line("  Course {$courseId} ({$courseName}): {$count}");
        }

        $this->warn("\nAction: assign these to an exam via the CMS question editor, or delete if they are no longer needed.");
        return self::SUCCESS;
    }
}
