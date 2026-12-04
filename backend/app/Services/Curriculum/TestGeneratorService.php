<?php

namespace App\Services\Curriculum;

use App\Models\Blueprint;
use App\Models\BlueprintArea;
use App\Models\Question;
use App\Models\Exam;
use App\Models\ExamQuestion;
use Illuminate\Support\Collection;

class TestGeneratorService
{
    public function generateFromBlueprint(
        int $blueprintId,
        int $totalQuestions = 50,
        ?string $title = null,
        ?int $createdBy = null,
        ?int $durationMinutes = 120
    ): Exam {
        throw new \RuntimeException('generateFromBlueprint needs to be updated for the new blueprint schema.');
    }

    public function generateWeaknessBasedExam(
        int $userId,
        array $weakAreas,
        int $totalQuestions = 20,
        ?int $createdBy = null,
        ?string $title = null
    ): ?Exam {
        $questionIds = collect();

        foreach ($weakAreas as $area) {
            if (isset($area['type']) && isset($area['id'])) {
                $query = Question::where('approved', true);

                if ($area['type'] === 'topic') {
                    $query->where('topic_id', $area['id']);
                } elseif ($area['type'] === 'chapter') {
                    $query->where('chapter_id', $area['id']);
                } elseif ($area['type'] === 'course') {
                    $query->where('course_id', $area['id']);
                }

                $count = min(isset($area['count']) ? $area['count'] : 5, $totalQuestions / max(1, count($weakAreas)));
                $picked = $query->inRandomOrder()->take((int) $count)->pluck('id');
                $questionIds = $questionIds->merge($picked);
            }
        }

        if ($questionIds->isEmpty()) {
            return null;
        }

        $finalIds = $questionIds->unique()->shuffle()->take($totalQuestions);

        $exam = Exam::create([
            'title' => $title ?? "Weakness-Focused Practice - " . now()->format('M d, Y'),
            'description' => 'Practice exam targeting identified weak areas.',
            'department_id' => auth()->user()->department_id,
            'created_by' => $createdBy ?? auth()->id(),
            'duration_minutes' => $totalQuestions * 3,
            'total_points' => $finalIds->count(),
            'exam_type' => 'practice',
            'status' => 'draft',
            'is_active' => false,
        ]);

        foreach ($finalIds as $index => $questionId) {
            ExamQuestion::create([
                'exam_id' => $exam->id,
                'question_id' => $questionId,
                'points' => 1,
                'order_number' => $index + 1,
            ]);
        }

        return $exam;
    }
}
