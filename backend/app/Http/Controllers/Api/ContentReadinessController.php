<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Jobs\AIQuestionAnalysisJob;
use App\Models\Question;
use App\Services\AI\AIQuestionAnalyzer;
use App\Services\AI\OpenAIService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ContentReadinessController extends Controller
{
    public function questionGap(Request $request, int $questionId): JsonResponse
    {
        $question = Question::with(['options', 'topic.chapter.course', 'subTopic'])->find($questionId);

        if (! $question) {
            return response()->json(['success' => false, 'message' => 'Question not found'], 404);
        }

        $analyzer = new AIQuestionAnalyzer(new OpenAIService());
        $analysis = $analyzer->analyzeContentGaps($question);
        $readiness = $analyzer->calculateReadinessScore($question);

        return response()->json([
            'success' => true,
            'data' => [
                'question_id' => $question->id,
                'question_text' => $question->question_text,
                'readiness' => $readiness,
                'quality' => $analysis['quality'],
                'missing_fields' => $analysis['missing_fields'],
            ],
        ]);
    }

    public function improveQuestion(Request $request, int $questionId): JsonResponse
    {
        $validated = $request->validate([
            'generate_types' => 'nullable|array',
            'generate_types.*' => 'string|in:explanation,difficulty,bloom_level,correct_answer,topic,subtopic',
        ]);

        $question = Question::with(['options', 'topic.chapter.course', 'subTopic'])->find($questionId);

        if (! $question) {
            return response()->json(['success' => false, 'message' => 'Question not found'], 404);
        }

        $generateTypes = $validated['generate_types'] ?? ['explanation', 'difficulty', 'bloom_level'];

        $analyzer = new AIQuestionAnalyzer(new OpenAIService());
        $suggestions = $analyzer->generateSuggestions($question, $generateTypes);

        if (empty($suggestions) || isset($suggestions['error'])) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to generate suggestions',
                'error' => $suggestions['error'] ?? 'Unknown error',
            ], 500);
        }

        $saved = [];
        foreach ($suggestions as $type => $value) {
            if ($type === 'confidence_score') continue;

            $oldValue = match ($type) {
                'explanation' => $question->explanation,
                'difficulty' => $question->difficulty,
                'bloom_level' => $question->domain,
                'correct_answer' => $question->answer,
                default => null,
            };

            if (is_array($value)) {
                $oldValue = is_string($oldValue) ? $oldValue : json_encode($oldValue);
                $confidence = $value['confidence_score'] ?? $suggestions['confidence_score'] ?? 0.5;
            } else {
                $confidence = $suggestions['confidence_score'] ?? 0.5;
            }

            $saved[] = $question->aiSuggestions()->updateOrCreate(
                ['type' => $type, 'status' => 'pending'],
                [
                    'old_value' => $oldValue,
                    'suggested_value' => is_array($value) ? $value : ['value' => $value],
                    'confidence_score' => $confidence,
                    'generated_by' => 'ai',
                ]
            );
        }

        return response()->json([
            'success' => true,
            'data' => [
                'question_id' => $question->id,
                'suggestions_saved' => count($saved),
                'suggestions' => $saved,
            ],
        ]);
    }

    public function bulkScan(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'topic_id' => 'nullable|integer|exists:topics,id',
            'course_id' => 'nullable|integer|exists:courses,id',
            'department_id' => 'nullable|integer|exists:departments,id',
            'limit' => 'nullable|integer|min:1|max:500',
            'generate_types' => 'nullable|array',
            'generate_types.*' => 'string|in:explanation,difficulty,bloom_level,correct_answer,topic,subtopic',
        ]);

        $query = Question::with(['topic', 'subTopic'])
            ->whereDoesntHave('aiSuggestions', fn ($q) => $q->where('status', 'pending'));

        if (! empty($validated['topic_id'])) {
            $query->where('topic_id', $validated['topic_id']);
        }

        if (! empty($validated['course_id'])) {
            $query->where('course_id', $validated['course_id']);
        }

        if (! empty($validated['department_id'])) {
            $query->whereHas('topic', function ($q) use ($validated) {
                $q->where('department_id', $validated['department_id']);
            });
        }

        $limit = $validated['limit'] ?? 50;
        $questions = $query->limit($limit)->get();

        $generateTypes = $validated['generate_types'] ?? ['explanation', 'difficulty', 'bloom_level'];

        $dispatched = 0;
        foreach ($questions as $question) {
            AIQuestionAnalysisJob::dispatch($question->id, $generateTypes)->onQueue('ai-analysis');
            $dispatched++;
        }

        return response()->json([
            'success' => true,
            'data' => [
                'questions_queued' => $dispatched,
                'generate_types' => $generateTypes,
            ],
        ]);
    }

    public function readinessOverview(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'topic_id' => 'nullable|integer|exists:topics,id',
            'course_id' => 'nullable|integer|exists:courses,id',
        ]);

        $query = Question::query();

        if (! empty($validated['topic_id'])) {
            $query->where('topic_id', $validated['topic_id']);
        }

        if (! empty($validated['course_id'])) {
            $query->where('course_id', $validated['course_id']);
        }

        $total = (clone $query)->count();

        $withExplanation = (clone $query)->whereNotNull('explanation')
            ->where('explanation', '!=', '')
            ->count();

        $withDifficulty = (clone $query)->whereNotNull('difficulty')
            ->where('difficulty', '!=', '')
            ->count();

        $withDomain = (clone $query)->whereNotNull('domain')
            ->where('domain', '!=', '')
            ->count();

        $withCorrectAnswer = DB::table('question_options')
            ->whereIn('question_id', $query->pluck('questions.id'))
            ->where('is_correct', true)
            ->distinct('question_id')
            ->count('question_id');

        $pendingSuggestions = DB::table('ai_content_suggestions')
            ->where('status', 'pending')
            ->count();

        return response()->json([
            'success' => true,
            'data' => [
                'total_questions' => $total,
                'with_explanation' => $withExplanation,
                'with_difficulty' => $withDifficulty,
                'with_bloom_level' => $withDomain,
                'with_correct_answer' => $withCorrectAnswer,
                'missing_explanation' => $total - $withExplanation,
                'missing_difficulty' => $total - $withDifficulty,
                'missing_bloom_level' => $total - $withDomain,
                'missing_correct_answer' => $total - $withCorrectAnswer,
                'pending_ai_suggestions' => $pendingSuggestions,
                'readiness_percentage' => $total > 0
                    ? round((($withExplanation + $withDifficulty + $withDomain + $withCorrectAnswer) / ($total * 4)) * 100, 1)
                    : 0,
            ],
        ]);
    }
}
