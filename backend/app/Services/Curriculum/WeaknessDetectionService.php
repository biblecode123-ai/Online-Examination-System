<?php

namespace App\Services\Curriculum;

use App\Models\ExamAttempt;
use App\Models\StudentAnswer;
use App\Models\Question;
use App\Models\Topic;
use App\Models\Course;
use App\Models\Chapter;
use App\Models\StudentWeaknessSnapshot;
use Illuminate\Support\Collection;

class WeaknessDetectionService
{
    private const STRONG_THRESHOLD = 80;
    private const WEAK_THRESHOLD = 60;

    public function classifyScore(float $score): string
    {
        if ($score >= self::STRONG_THRESHOLD) return 'strong';
        if ($score >= self::WEAK_THRESHOLD) return 'average';
        return 'weak';
    }

    public function analyzeByTopics(int $userId): Collection
    {
        $answers = StudentAnswer::whereHas('examAttempt', function ($q) use ($userId) {
            $q->where('user_id', $userId)->where('status', 'completed');
        })->with('question.topic')->get();

        $grouped = $answers->groupBy(fn ($a) => $a->question->topic_id);

        return $grouped->map(function ($items, $topicId) {
            $topic = $items->first()->question->topic;
            $total = $items->count();
            $correct = $items->where('is_correct', true)->count();
            $score = $total > 0 ? round(($correct / $total) * 100, 2) : 0;

            return [
                'type' => 'topic',
                'reference_id' => (int) $topicId,
                'reference_name' => $topic?->topic_name ?? "Topic #{$topicId}",
                'score' => $score,
                'classification' => $this->classifyScore($score),
                'total_questions_attempted' => $total,
                'correct_answers' => $correct,
            ];
        })->values();
    }

    public function analyzeByChapters(int $userId): Collection
    {
        $answers = StudentAnswer::whereHas('examAttempt', function ($q) use ($userId) {
            $q->where('user_id', $userId)->where('status', 'completed');
        })->with('question.chapter')->get()
            ->filter(fn ($a) => $a->question->chapter_id);

        $grouped = $answers->groupBy(fn ($a) => $a->question->chapter_id);

        return $grouped->map(function ($items, $chapterId) {
            $chapter = $items->first()->question->chapter;
            $total = $items->count();
            $correct = $items->where('is_correct', true)->count();
            $score = $total > 0 ? round(($correct / $total) * 100, 2) : 0;

            return [
                'type' => 'chapter',
                'reference_id' => (int) $chapterId,
                'reference_name' => $chapter?->name ?? "Chapter #{$chapterId}",
                'score' => $score,
                'classification' => $this->classifyScore($score),
                'total_questions_attempted' => $total,
                'correct_answers' => $correct,
            ];
        })->values();
    }

    public function analyzeByCourses(int $userId): Collection
    {
        $answers = StudentAnswer::whereHas('examAttempt', function ($q) use ($userId) {
            $q->where('user_id', $userId)->where('status', 'completed');
        })->with('question.course')->get()
            ->filter(fn ($a) => $a->question->course_id);

        $grouped = $answers->groupBy(fn ($a) => $a->question->course_id);

        return $grouped->map(function ($items, $courseId) {
            $course = $items->first()->question->course;
            $total = $items->count();
            $correct = $items->where('is_correct', true)->count();
            $score = $total > 0 ? round(($correct / $total) * 100, 2) : 0;

            return [
                'type' => 'course',
                'reference_id' => (int) $courseId,
                'reference_name' => $course?->name ?? "Course #{$courseId}",
                'score' => $score,
                'classification' => $this->classifyScore($score),
                'total_questions_attempted' => $total,
                'correct_answers' => $correct,
            ];
        })->values();
    }

    public function analyzeByBlueprintAreas(int $userId, int $blueprintId): Collection
    {
        return collect();
    }

    public function takeSnapshot(int $userId): Collection
    {
        $snapshots = collect();

        foreach (['topic' => 'analyzeByTopics', 'chapter' => 'analyzeByChapters', 'course' => 'analyzeByCourses'] as $type => $method) {
            $results = $this->$method($userId);
            foreach ($results as $result) {
                $snapshot = StudentWeaknessSnapshot::updateOrCreate(
                    [
                        'user_id' => $userId,
                        'analyzed_type' => $type,
                        'reference_id' => $result['reference_id'],
                    ],
                    [
                        'reference_name' => $result['reference_name'],
                        'score' => $result['score'],
                        'classification' => $result['classification'],
                        'total_questions_attempted' => $result['total_questions_attempted'],
                        'correct_answers' => $result['correct_answers'],
                        'calculated_at' => now(),
                    ]
                );
                $snapshots->push($snapshot);
            }
        }

        return $snapshots;
    }
}
