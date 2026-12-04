<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\QuestionQualityService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class QuestionQualityController extends Controller
{
    public function __construct(
        protected QuestionQualityService $qualityService
    ) {}

    public function index(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'search' => 'nullable|string|max:255',
            'label' => 'nullable|string|in:missing_topic,missing_explanation,missing_correct_answer',
            'labels' => 'nullable|array',
            'labels.*' => 'string|in:missing_topic,missing_explanation,missing_correct_answer',
            'sort' => 'nullable|string|in:newest,oldest,question_id',
            'page' => 'nullable|integer|min:1',
            'per_page' => 'nullable|integer|min:1|max:100',
        ]);

        $result = $this->qualityService->getQualityQuestions($validated);

        return response()->json($result);
    }

    public function statistics(): JsonResponse
    {
        $stats = $this->qualityService->getStatistics();

        return response()->json($stats);
    }
}
