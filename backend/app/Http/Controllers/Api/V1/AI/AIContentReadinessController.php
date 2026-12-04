<?php

namespace App\Http\Controllers\Api\V1\AI;

use App\Http\Controllers\Api\V1\BaseController;
use App\Models\AIContentSuggestion;
use App\Models\Question;
use App\Services\AI\AIQuestionAnalyzer;
use App\Jobs\AIQuestionAnalysisJob;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class AIContentReadinessController extends BaseController
{
    protected AIQuestionAnalyzer $analyzer;

    public function __construct(AIQuestionAnalyzer $analyzer)
    {
        $this->analyzer = $analyzer;
    }

    public function contentAnalysis(int $id): JsonResponse
    {
        try {
            $question = Question::with(['options', 'topic.chapter.course', 'subTopic'])->findOrFail($id);
            $result = $this->analyzer->analyzeContentGaps($question);
            return $this->successResponse($result, 'Content analysis completed');
        } catch (\Exception $e) {
            return $this->notFoundResponse('Question not found');
        }
    }

    public function aiImprove(Request $request, int $id): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'generate' => 'required|array|min:1',
            'generate.*' => 'string|in:correct_answer,explanation,topic,subtopic,difficulty,domain,bloom_level',
        ]);

        if ($validator->fails()) {
            return $this->validationErrorResponse($validator->errors()->toArray());
        }

        try {
            $question = Question::with(['options', 'topic.chapter.course', 'subTopic'])->findOrFail($id);
        } catch (\Illuminate\Database\Eloquent\ModelNotFoundException $e) {
            return $this->notFoundResponse('Question not found');
        }

        // Set user context for AI request logging
        $this->analyzer->setUserContext($request->user()?->id);

        try {
            $analysis = $this->analyzer->analyzeContentGaps($question);

            try {
                $suggestions = $this->analyzer->generateSuggestions($question, $request->generate);
            } catch (\RuntimeException $e) {
                $msg = $e->getMessage();
                if (str_contains($msg, 'No AI API keys') || str_contains($msg, 'HTTP 401') || str_contains($msg, 'HTTP 403')) {
                    return $this->errorResponse('AI service unavailable: ' . $msg, 503);
                }
                return $this->serverErrorResponse('AI service error: ' . $msg);
            }

            if (!empty($suggestions['error'])) {
                $errorMsg = $suggestions['error'];
                return $this->errorResponse('AI service error: ' . $errorMsg, 503);
            }

            if (empty($suggestions)) {
                return $this->errorResponse('AI returned no suggestions for this question', 422);
            }

            $stored = [];
            DB::beginTransaction();
            try {
                foreach ($request->generate as $type) {
                    if (!isset($analysis['quality'][$type]) || $analysis['quality'][$type]['exists']) {
                        continue;
                    }

                    $suggestedValue = $this->extractSuggestionForType($suggestions, $type);
                    if ($suggestedValue === null) {
                        continue;
                    }

                    $oldValue = $this->getOldValue($question, $type);

                    $suggestion = AIContentSuggestion::create([
                        'question_id' => $question->id,
                        'type' => $type,
                        'old_value' => $oldValue,
                        'suggested_value' => $suggestedValue,
                        'confidence_score' => $suggestions['confidence_score'] ?? 0.5,
                        'status' => 'pending',
                        'generated_by' => 'ai',
                    ]);

                    $stored[] = $suggestion->load('question:id,question_text');
                }
                DB::commit();
            } catch (\Exception $e) {
                DB::rollBack();
                return $this->serverErrorResponse('Failed to store suggestions', $e);
            }

            $readiness = $this->analyzer->calculateReadinessScore($question);

            return $this->successResponse([
                'suggestions' => $stored,
                'readiness' => $readiness,
                'ai_raw' => $suggestions,
            ], 'AI suggestions generated successfully');
        } catch (\Exception $e) {
            report($e);
            return $this->serverErrorResponse('AI improvement failed: ' . $e->getMessage());
        }
    }

    public function scan(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'filters' => 'sometimes|array',
            'filters.missing_explanation' => 'sometimes|boolean',
            'filters.missing_answer' => 'sometimes|boolean',
            'filters.course_id' => 'sometimes|integer|exists:courses,id',
            'filters.topic_id' => 'sometimes|integer|exists:topics,id',
            'filters.exam_id' => 'sometimes|integer|exists:exams,id',
            'limit' => 'sometimes|integer|min:1|max:200',
        ]);

        if ($validator->fails()) {
            return $this->validationErrorResponse($validator->errors()->toArray());
        }

        try {
            $limit = $request->input('limit', 50);
            $filters = $request->input('filters', []);

            $query = Question::with(['options', 'topic.chapter.course']);

            if (!empty($filters['missing_explanation'])) {
                $query->where(function ($q) {
                    $q->whereNull('explanation')->orWhere('explanation', '');
                });
            }

            if (!empty($filters['missing_answer'])) {
                $query->where(function ($q) {
                    $q->whereDoesntHave('options', function ($oq) {
                        $oq->where('is_correct', true);
                    })->where(function ($inner) {
                        $inner->whereNull('answer')->orWhere('answer', '');
                    });
                });
            }

            if (!empty($filters['course_id'])) {
                $query->where('course_id', $filters['course_id']);
            }

            if (!empty($filters['topic_id'])) {
                $query->where('topic_id', $filters['topic_id']);
            }

            if (!empty($filters['exam_id'])) {
                $query->where('exam_id', $filters['exam_id']);
            }

            $questions = $query->limit($limit)->get();

            if ($questions->isEmpty()) {
                return $this->successResponse([
                    'job_id' => null,
                    'message' => 'No incomplete questions found matching the filters',
                ]);
            }

            $job = AIQuestionAnalysisJob::dispatch($questions->pluck('id')->toArray());

            return $this->successResponse([
                'processed' => $questions->count(),
                'completed' => 0,
                'failed' => 0,
                'job_id' => $job ? $job->getJobId() : null,
                'message' => 'AI analysis job queued for ' . $questions->count() . ' questions',
            ], 'AI scan initiated');
        } catch (\Exception $e) {
            return $this->serverErrorResponse('Failed to initiate AI scan', $e);
        }
    }

    public function index(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'status' => 'sometimes|string|in:pending,approved,rejected',
            'type' => 'sometimes|string|in:correct_answer,explanation,topic,subtopic,difficulty,bloom_level',
            'question_id' => 'sometimes|integer|exists:questions,id',
            'confidence_min' => 'sometimes|numeric|min:0|max:1',
            'per_page' => 'sometimes|integer|min:1|max:100',
        ]);

        if ($validator->fails()) {
            return $this->validationErrorResponse($validator->errors()->toArray());
        }

        try {
            $query = AIContentSuggestion::with(['question:id,question_text']);

            if ($request->filled('status')) {
                $query->where('status', $request->status);
            }

            if ($request->filled('type')) {
                $query->where('type', $request->type);
            }

            if ($request->filled('question_id')) {
                $query->where('question_id', $request->question_id);
            }

            if ($request->filled('confidence_min')) {
                $query->where('confidence_score', '>=', $request->confidence_min);
            }

            $perPage = $request->input('per_page', 20);
            $suggestions = $query->latest()->paginate($perPage);

            return $this->paginatedResponse($suggestions, 'Suggestions retrieved successfully');
        } catch (\Exception $e) {
            return $this->serverErrorResponse('Failed to retrieve suggestions', $e);
        }
    }

    public function approve(Request $request, int $id): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'apply' => 'sometimes|boolean',
        ]);

        if ($validator->fails()) {
            return $this->validationErrorResponse($validator->errors()->toArray());
        }

        try {
            $suggestion = AIContentSuggestion::with('question')->findOrFail($id);

            if ($suggestion->status !== 'pending') {
                return $this->errorResponse('Suggestion is already ' . $suggestion->status, 422);
            }

            $apply = $request->input('apply', true);

            DB::beginTransaction();
            try {
                if ($apply) {
                    $this->applySuggestion($suggestion);
                }

                $suggestion->update(['status' => 'approved']);

                DB::commit();
            } catch (\Exception $e) {
                DB::rollBack();
                report($e);
                return $this->serverErrorResponse('Failed to approve suggestion: ' . $e->getMessage(), $e);
            }

            return $this->successResponse(
                $suggestion->fresh()->load('question:id,question_text'),
                'Suggestion approved successfully'
            );
        } catch (\Exception $e) {
            return $this->notFoundResponse('Suggestion not found');
        }
    }

    public function reject(Request $request, int $id): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'reason' => 'sometimes|string|max:1000',
        ]);

        if ($validator->fails()) {
            return $this->validationErrorResponse($validator->errors()->toArray());
        }

        try {
            $suggestion = AIContentSuggestion::findOrFail($id);

            if ($suggestion->status !== 'pending') {
                return $this->errorResponse('Suggestion is already ' . $suggestion->status, 422);
            }

            $suggestion->update([
                'status' => 'rejected',
                'rejection_reason' => $request->input('reason'),
            ]);

            return $this->successResponse(
                $suggestion->fresh()->load('question:id,question_text'),
                'Suggestion rejected'
            );
        } catch (\Exception $e) {
            return $this->notFoundResponse('Suggestion not found');
        }
    }

    public function bulkCategorize(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'exam_id' => 'required|exists:exams,id',
            'question_ids' => 'sometimes|array',
            'question_ids.*' => 'integer|exists:questions,id',
        ]);

        if ($validator->fails()) {
            return $this->validationErrorResponse($validator->errors()->toArray());
        }

        $examId = $request->input('exam_id');

        $query = Question::with(['options', 'topic.chapter.course', 'subTopic'])
            ->whereHas('exams', function ($q) use ($examId) {
                $q->where('exams.id', $examId);
            });

        if ($request->has('question_ids') && !empty($request->input('question_ids'))) {
            $query->whereIn('questions.id', $request->input('question_ids'));
        } else {
            $query->where(function ($q) {
                $q->whereNull('domain')->orWhere('domain', '');
            })->orWhere(function ($q) {
                $q->whereNull('bloom_level')->orWhere('bloom_level', '');
            });
        }

        $questions = $query->get();

        if ($questions->isEmpty()) {
            return $this->successResponse([
                'processed' => 0,
                'updated' => 0,
                'results' => [],
                'message' => 'All questions already have domain and bloom_level set',
            ]);
        }

        $results = [];
        $updated = 0;

        foreach ($questions as $question) {
            $generateTypes = [];
            if (empty($question->domain)) {
                $generateTypes[] = 'domain';
            }
            if (empty($question->bloom_level)) {
                $generateTypes[] = 'bloom_level';
            }

            if (empty($generateTypes)) {
                $results[] = [
                    'question_id' => $question->id,
                    'status' => 'skipped',
                    'message' => 'Already categorized',
                ];
                continue;
            }

            try {
                $suggestions = $this->analyzer->generateSuggestions($question, $generateTypes);

                if (!empty($suggestions['error'])) {
                    $results[] = [
                        'question_id' => $question->id,
                        'status' => 'error',
                        'message' => $suggestions['error'],
                    ];
                    continue;
                }

                $updates = [];
                if (isset($suggestions['domain']) && in_array($suggestions['domain'], ['cognitive', 'affective', 'psychomotor'])) {
                    $updates['domain'] = $suggestions['domain'];
                }
                if (isset($suggestions['bloom_level']) && in_array($suggestions['bloom_level'], ['remember', 'understand', 'apply', 'analyze', 'evaluate', 'create'])) {
                    $updates['bloom_level'] = $suggestions['bloom_level'];
                }

                if (!empty($updates)) {
                    $question->update($updates);
                    $updated++;
                }

                $results[] = [
                    'question_id' => $question->id,
                    'status' => 'updated',
                    'domain' => $updates['domain'] ?? $question->domain,
                    'bloom_level' => $updates['bloom_level'] ?? $question->bloom_level,
                    'confidence' => $suggestions['confidence_score'] ?? null,
                ];
            } catch (\Exception $e) {
                $results[] = [
                    'question_id' => $question->id,
                    'status' => 'error',
                    'message' => $e->getMessage(),
                ];
            }
        }

        return $this->successResponse([
            'processed' => $questions->count(),
            'updated' => $updated,
            'results' => $results,
        ], "Bulk categorization complete: {$updated}/{$questions->count()} questions updated");
    }

    private function extractSuggestionForType(array $suggestions, string $type): mixed
    {
        return match ($type) {
            'correct_answer' => $suggestions['correct_answer'] ?? null,
            'explanation' => $suggestions['explanation'] ?? null,
            'topic' => $suggestions['suggested_topic'] ?? null,
            'subtopic' => $suggestions['suggested_subtopic'] ?? null,
            'difficulty' => ['value' => $suggestions['difficulty'] ?? null],
            'domain' => ['value' => $suggestions['domain'] ?? null],
            'bloom_level' => ['value' => $suggestions['bloom_level'] ?? null],
            default => null,
        };
    }

    private function getOldValue(Question $question, string $type): ?string
    {
        return match ($type) {
            'correct_answer' => $question->options->where('is_correct', true)->first()?->option_text,
            'explanation' => $question->explanation,
            'topic' => $question->topic?->topic_name,
            'subtopic' => $question->subTopic?->name,
            'difficulty' => $question->difficulty,
            'domain' => $question->domain,
            'bloom_level' => $question->bloom_level,
            default => null,
        };
    }

    private function applySuggestion(AIContentSuggestion $suggestion): void
    {
        $question = $suggestion->question;

        if (!$question) {
            throw new \RuntimeException('Question not found for suggestion');
        }

        $value = $suggestion->suggested_value;
        if (is_null($value) || !is_array($value)) {
            return;
        }

        match ($suggestion->type) {
            'correct_answer' => $this->applyCorrectAnswer($question, $value),
            'explanation' => $this->applyExplanation($question, $value),
            'topic' => $this->applyTopic($question, $value),
            'subtopic' => $this->applySubtopic($question, $value),
            'difficulty' => $this->applySimpleField($question, 'difficulty', $value['value'] ?? $value['difficulty'] ?? null),
            'domain' => $this->applySimpleField($question, 'domain', $value['value'] ?? $value['domain'] ?? null),
            'bloom_level' => $this->applySimpleField($question, 'bloom_level', $value['value'] ?? $value['bloom_level'] ?? null),
            default => null,
        };
    }

    private function applyCorrectAnswer(Question $question, array $suggested): void
    {
        if (isset($suggested['option_id'])) {
            $optionExists = $question->options()->where('id', $suggested['option_id'])->exists();
            if ($optionExists) {
                $question->options()->update(['is_correct' => false]);
                $question->options()->where('id', $suggested['option_id'])->update(['is_correct' => true]);
            }
        }
    }

    private function applyExplanation(Question $question, array $suggested): void
    {
        $text = $suggested['text'] ?? $suggested['value'] ?? $suggested['explanation'] ?? null;
        if (!empty($text)) {
            $question->update(['explanation' => $text]);
        }
    }

    private function applyTopic(Question $question, array $suggested): void
    {
        if (isset($suggested['id'])) {
            $topic = \App\Models\Topic::withTrashed()->find($suggested['id']);
            if ($topic) {
                $question->update(['topic_id' => $topic->id]);
            }
        } elseif (isset($suggested['name'])) {
            $attrs = ['topic_name' => $suggested['name']];
            $defaults = ['description' => $suggested['description'] ?? ''];
            if (!empty($suggested['chapter_id'])) {
                $defaults['chapter_id'] = $suggested['chapter_id'];
            }
            $topic = \App\Models\Topic::firstOrCreate($attrs, $defaults);
            $question->update(['topic_id' => $topic->id]);
        }
    }

    private function applySubtopic(Question $question, array $suggested): void
    {
        if (isset($suggested['id'])) {
            $subtopic = \App\Models\SubTopic::withTrashed()->find($suggested['id']);
            if ($subtopic) {
                $question->update(['sub_topic_id' => $subtopic->id]);
            }
        } elseif (isset($suggested['name'])) {
            $topicId = $question->topic_id;
            if (!$topicId) {
                return;
            }
            $subtopic = \App\Models\SubTopic::firstOrCreate(
                ['name' => $suggested['name'], 'topic_id' => $topicId],
                ['description' => $suggested['description'] ?? '', 'topic_id' => $topicId]
            );
            $question->update(['sub_topic_id' => $subtopic->id]);
        }
    }

    private function applySimpleField(Question $question, string $field, mixed $value): void
    {
        if (!empty($value)) {
            $question->update([$field => $value]);
        }
    }
}
