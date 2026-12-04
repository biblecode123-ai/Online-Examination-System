<?php

namespace App\Services;

use App\Models\Question;
use Illuminate\Support\Facades\DB;

class QuestionQualityService
{
    public function getQualityQuestions(array $filters = []): array
    {
        $query = Question::with([
            'topic.chapter.course',
            'options',
        ]);

        $query = $this->applySearch($query, $filters);
        $query = $this->applyLabelFilters($query, $filters);

        $total = (clone $query)->toBase()->count();

        $query = $this->applySorting($query, $filters);

        $perPage = min((int) ($filters['per_page'] ?? 25), 100);
        $currentPage = (int) ($filters['page'] ?? 1);

        $questions = $query->skip(($currentPage - 1) * $perPage)->take($perPage)->get();

        $data = $questions->map(function (Question $question) {
            $labels = $this->computeLabels($question);

            return [
                'id' => $question->id,
                'question' => $question->question_text,
                'course' => $this->resolveCourse($question),
                'chapter' => $this->resolveChapter($question),
                'topic' => $question->topic ? [
                    'id' => $question->topic->id,
                    'name' => $question->topic->topic_name,
                ] : null,
                'labels' => $labels,
                'is_complete' => empty($labels),
            ];
        });

        return [
            'data' => $data->values()->all(),
            'meta' => [
                'current_page' => $currentPage,
                'per_page' => $perPage,
                'total' => $total,
            ],
        ];
    }

    public function getStatistics(): array
    {
        $totalQuestions = Question::count();

        $missingTopic = Question::whereNull('topic_id')->count();

        $missingExplanation = Question::where(function ($q) {
            $q->whereNull('explanation')
                ->orWhere('explanation', '')
                ->orWhereRaw("TRIM(explanation) = ''");
        })->count();

        $missingCorrectAnswer = Question::whereNotIn('id', function ($sub) {
            $sub->select('question_id')
                ->from('question_options')
                ->where('is_correct', true)
                ->groupBy('question_id');
        })->count();

        $hasAnyIssue = Question::where(function ($q) {
            $q->whereNull('topic_id')
                ->orWhere(function ($eq) {
                    $eq->whereNull('explanation')
                        ->orWhere('explanation', '')
                        ->orWhereRaw("TRIM(explanation) = ''");
                })
                ->orWhereNotIn('id', function ($sub) {
                    $sub->select('question_id')
                        ->from('question_options')
                        ->where('is_correct', true)
                        ->groupBy('question_id');
                });
        })->count();

        $incompleteQuestions = $hasAnyIssue;

        return [
            'total_questions' => $totalQuestions,
            'complete_questions' => $totalQuestions - $incompleteQuestions,
            'incomplete_questions' => $incompleteQuestions,
            'missing_correct_answer' => $missingCorrectAnswer,
            'missing_explanation' => $missingExplanation,
            'missing_topic' => $missingTopic,
        ];
    }

    public function computeLabels(Question $question): array
    {
        $labels = [];

        if ($question->relationLoaded('options')) {
            if ($question->options->isEmpty() || !$question->options->contains('is_correct', true)) {
                $labels[] = 'Missing Correct Answer';
            }
        } else {
            $hasCorrect = $question->options()->where('is_correct', true)->exists();
            if (!$hasCorrect) {
                $labels[] = 'Missing Correct Answer';
            }
        }

        if (empty(trim((string) $question->explanation))) {
            $labels[] = 'Missing Explanation';
        }

        if (is_null($question->topic_id)) {
            $labels[] = 'Missing Topic';
        }

        return $labels;
    }

    private function applySearch($query, array $filters): object
    {
        $search = $filters['search'] ?? null;
        if (empty($search)) {
            return $query;
        }

        return $query->where(function ($q) use ($search) {
            $q->where('question_text', 'LIKE', "%{$search}%")
                ->orWhereHas('topic', fn ($tq) => $tq->where('topic_name', 'LIKE', "%{$search}%"))
                ->orWhereHas('topic.chapter', fn ($cq) => $cq->where('title', 'LIKE', "%{$search}%"))
                ->orWhereHas('topic.chapter.course', fn ($coq) => $coq->where('name', 'LIKE', "%{$search}%"));
        });
    }

    private function applyLabelFilters($query, array $filters): object
    {
        $label = $filters['label'] ?? null;
        $labels = $filters['labels'] ?? null;

        $requestedLabels = [];
        if ($label) {
            $requestedLabels[] = $label;
        }
        if ($labels && is_array($labels)) {
            $requestedLabels = array_merge($requestedLabels, $labels);
        }

        $requestedLabels = array_map('strtolower', $requestedLabels);
        $requestedLabels = array_unique($requestedLabels);

        if (empty($requestedLabels)) {
            return $query;
        }

        foreach ($requestedLabels as $labelFilter) {
            $query->where(function ($q) use ($labelFilter) {
                match ($labelFilter) {
                    'missing_topic' => $q->whereNull('topic_id'),
                    'missing_explanation' => $q->where(function ($eq) {
                        $eq->whereNull('explanation')
                            ->orWhere('explanation', '')
                            ->orWhereRaw("TRIM(explanation) = ''");
                    }),
                    'missing_correct_answer' => $q->whereNotIn('id', function ($sub) {
                        $sub->select('question_id')
                            ->from('question_options')
                            ->where('is_correct', true)
                            ->groupBy('question_id');
                    }),
                    default => null,
                };
            });
        }

        return $query;
    }

    private function applySorting($query, array $filters): object
    {
        $sort = $filters['sort'] ?? 'newest';

        return match ($sort) {
            'oldest' => $query->orderBy('id', 'asc'),
            'question_id' => $query->orderBy('id', 'asc'),
            default => $query->orderBy('id', 'desc'),
        };
    }

    private function resolveCourse(Question $question): ?array
    {
        if ($question->topic && $question->topic->chapter && $question->topic->chapter->course) {
            return [
                'id' => $question->topic->chapter->course->id,
                'name' => $question->topic->chapter->course->name,
            ];
        }

        return null;
    }

    private function resolveChapter(Question $question): ?array
    {
        if ($question->topic && $question->topic->chapter) {
            return [
                'id' => $question->topic->chapter->id,
                'name' => $question->topic->chapter->title,
            ];
        }

        return null;
    }
}
