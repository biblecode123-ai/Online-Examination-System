<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AIContentSuggestion;
use App\Models\Question;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class AISuggestionController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'question_id' => 'nullable|integer|exists:questions,id',
            'status' => 'nullable|string|in:pending,approved,rejected',
            'type' => 'nullable|string',
            'min_confidence' => 'nullable|numeric|min:0|max:1',
            'sort' => 'nullable|string|in:newest,oldest,confidence',
            'page' => 'nullable|integer|min:1',
            'per_page' => 'nullable|integer|min:1|max:100',
        ]);

        $query = AIContentSuggestion::with(['question']);

        if (! empty($validated['question_id'])) {
            $query->where('question_id', $validated['question_id']);
        }

        if (! empty($validated['status'])) {
            $query->where('status', $validated['status']);
        }

        if (! empty($validated['type'])) {
            $query->where('type', $validated['type']);
        }

        if (! empty($validated['min_confidence'])) {
            $query->where('confidence_score', '>=', $validated['min_confidence']);
        }

        $sort = $validated['sort'] ?? 'newest';
        match ($sort) {
            'oldest' => $query->orderBy('created_at', 'asc'),
            'confidence' => $query->orderByDesc('confidence_score'),
            default => $query->orderByDesc('created_at'),
        };

        $perPage = $validated['per_page'] ?? 20;
        $suggestions = $query->paginate($perPage);

        return response()->json([
            'success' => true,
            'data' => $suggestions,
        ]);
    }

    public function approve(Request $request, int $id): JsonResponse
    {
        $suggestion = AIContentSuggestion::find($id);

        if (! $suggestion) {
            return response()->json(['success' => false, 'message' => 'Suggestion not found'], 404);
        }

        if ($suggestion->status !== 'pending') {
            return response()->json(['success' => false, 'message' => 'Suggestion is not pending'], 422);
        }

        $validated = $request->validate([
            'apply_to_question' => 'nullable|boolean',
        ]);

        $applyToQuestion = $validated['apply_to_question'] ?? true;

        DB::beginTransaction();

        try {
            $suggestion->approve();

            if ($applyToQuestion) {
                $question = Question::find($suggestion->question_id);

                if ($question) {
                    match ($suggestion->type) {
                        'explanation' => $question->update([
                            'explanation' => $suggestion->suggested_value['text'] ?? $suggestion->suggested_value['value'] ?? null,
                        ]),
                        'difficulty' => $question->update([
                            'difficulty' => $suggestion->suggested_value['value'] ?? null,
                        ]),
                        'bloom_level' => $question->update([
                            'domain' => $suggestion->suggested_value['value'] ?? null,
                        ]),
                        'correct_answer' => $question->update([
                            'answer' => $suggestion->suggested_value['value'] ?? null,
                        ]),
                        default => null,
                    };
                }
            }

            DB::commit();

            return response()->json([
                'success' => true,
                'data' => [
                    'id' => $suggestion->id,
                    'status' => 'approved',
                    'applied_to_question' => $applyToQuestion,
                ],
            ]);
        } catch (\Exception $e) {
            DB::rollBack();
            throw $e;
        }
    }

    public function reject(Request $request, int $id): JsonResponse
    {
        $suggestion = AIContentSuggestion::find($id);

        if (! $suggestion) {
            return response()->json(['success' => false, 'message' => 'Suggestion not found'], 404);
        }

        if ($suggestion->status !== 'pending') {
            return response()->json(['success' => false, 'message' => 'Suggestion is not pending'], 422);
        }

        $validated = $request->validate([
            'reason' => 'nullable|string|max:500',
        ]);

        $suggestion->reject($validated['reason'] ?? null);

        return response()->json([
            'success' => true,
            'data' => [
                'id' => $suggestion->id,
                'status' => 'rejected',
            ],
        ]);
    }

    public function approveBulk(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'ids' => 'required|array|min:1',
            'ids.*' => 'integer|exists:ai_content_suggestions,id',
            'apply_to_questions' => 'nullable|boolean',
        ]);

        $applyToQuestions = $validated['apply_to_questions'] ?? true;
        $approved = 0;

        DB::beginTransaction();

        try {
            foreach ($validated['ids'] as $id) {
                $suggestion = AIContentSuggestion::find($id);

                if (! $suggestion || $suggestion->status !== 'pending') {
                    continue;
                }

                $suggestion->approve();

                if ($applyToQuestions) {
                    $question = Question::find($suggestion->question_id);

                    if ($question) {
                        match ($suggestion->type) {
                            'explanation' => $question->update([
                                'explanation' => $suggestion->suggested_value['text'] ?? $suggestion->suggested_value['value'] ?? null,
                            ]),
                            'difficulty' => $question->update([
                                'difficulty' => $suggestion->suggested_value['value'] ?? null,
                            ]),
                            'bloom_level' => $question->update([
                                'domain' => $suggestion->suggested_value['value'] ?? null,
                            ]),
                            'correct_answer' => $question->update([
                                'answer' => $suggestion->suggested_value['value'] ?? null,
                            ]),
                            default => null,
                        };
                    }
                }

                $approved++;
            }

            DB::commit();

            return response()->json([
                'success' => true,
                'data' => [
                    'approved_count' => $approved,
                ],
            ]);
        } catch (\Exception $e) {
            DB::rollBack();
            throw $e;
        }
    }

    public function stats(): JsonResponse
    {
        $stats = AIContentSuggestion::selectRaw('
            status,
            type,
            COUNT(*) as count,
            AVG(confidence_score) as avg_confidence
        ')->groupBy('status', 'type')->get();

        $pendingCount = AIContentSuggestion::where('status', 'pending')->count();
        $approvedCount = AIContentSuggestion::where('status', 'approved')->count();
        $rejectedCount = AIContentSuggestion::where('status', 'rejected')->count();

        return response()->json([
            'success' => true,
            'data' => [
                'total' => $pendingCount + $approvedCount + $rejectedCount,
                'pending' => $pendingCount,
                'approved' => $approvedCount,
                'rejected' => $rejectedCount,
                'by_status_and_type' => $stats,
            ],
        ]);
    }
}
