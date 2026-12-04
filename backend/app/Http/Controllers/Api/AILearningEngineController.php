<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\StudyMaterial;
use App\Models\StudyMaterialAnalysis;
use App\Services\AILearningEngineService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AILearningEngineController extends Controller
{
    public function __construct(
        protected AILearningEngineService $engineService
    ) {}

    /**
     * Analyze a study material — extract concepts, summary, flashcards, objectives.
     */
    public function analyze(Request $request, int $materialId): JsonResponse
    {
        $material = StudyMaterial::findOrFail($materialId);

        // Check for existing analysis
        $existing = StudyMaterialAnalysis::where('study_material_id', $materialId)
            ->where('user_id', auth()->id())
            ->first();

        if ($existing) {
            return response()->json([
                'success' => true,
                'message' => 'Analysis already exists',
                'data' => $existing,
            ]);
        }

        $analysis = $this->engineService->analyzeMaterial($material, auth()->id());

        if (!$analysis) {
            return response()->json([
                'success' => false,
                'message' => 'Could not analyze material. Ensure the material has extractable content.',
            ], 422);
        }

        return response()->json([
            'success' => true,
            'message' => 'Material analyzed successfully',
            'data' => $analysis,
        ], 201);
    }

    /**
     * Get analysis for a specific material.
     */
    public function show(int $materialId): JsonResponse
    {
        $analysis = StudyMaterialAnalysis::where('study_material_id', $materialId)
            ->where('user_id', auth()->id())
            ->first();

        if (!$analysis) {
            return response()->json([
                'success' => false,
                'message' => 'No analysis found for this material',
            ], 404);
        }

        return response()->json([
            'success' => true,
            'data' => $analysis,
        ]);
    }

    /**
     * Get all analyses for the authenticated user.
     */
    public function index(Request $request): JsonResponse
    {
        $analyses = StudyMaterialAnalysis::where('user_id', auth()->id())
            ->with('studyMaterial')
            ->orderBy('created_at', 'desc')
            ->paginate($request->get('per_page', 20));

        return response()->json([
            'success' => true,
            'data' => $analyses,
        ]);
    }

    /**
     * Generate a summary for raw text content (standalone, no material required).
     */
    public function summarize(Request $request): JsonResponse
    {
        $request->validate([
            'content' => 'required|string|min:100|max:15000',
        ]);

        $summary = $this->engineService->generateSummary($request->input('content'));

        if (!$summary) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to generate summary',
            ], 422);
        }

        return response()->json([
            'success' => true,
            'data' => ['summary' => $summary],
        ]);
    }

    /**
     * Generate flashcards for raw text content.
     */
    public function flashcards(Request $request): JsonResponse
    {
        $request->validate([
            'content' => 'required|string|min:100|max:15000',
        ]);

        $flashcards = $this->engineService->generateFlashcards($request->input('content'));

        if (!$flashcards) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to generate flashcards',
            ], 422);
        }

        return response()->json([
            'success' => true,
            'data' => ['flashcards' => $flashcards],
        ]);
    }

    /**
     * Extract concepts from raw text content.
     */
    public function concepts(Request $request): JsonResponse
    {
        $request->validate([
            'content' => 'required|string|min:100|max:15000',
        ]);

        $concepts = $this->engineService->extractConcepts($request->input('content'));

        if (!$concepts) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to extract concepts',
            ], 422);
        }

        return response()->json([
            'success' => true,
            'data' => ['concepts' => $concepts],
        ]);
    }

    /**
     * Generate learning objectives from raw text content.
     */
    public function objectives(Request $request): JsonResponse
    {
        $request->validate([
            'content' => 'required|string|min:100|max:15000',
        ]);

        $objectives = $this->engineService->generateLearningObjectives($request->input('content'));

        if (!$objectives) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to generate learning objectives',
            ], 422);
        }

        return response()->json([
            'success' => true,
            'data' => ['learning_objectives' => $objectives],
        ]);
    }

    /**
     * Delete an analysis.
     */
    public function destroy(int $analysisId): JsonResponse
    {
        $analysis = StudyMaterialAnalysis::where('id', $analysisId)
            ->where('user_id', auth()->id())
            ->first();

        if (!$analysis) {
            return response()->json(['success' => false, 'message' => 'Not found'], 404);
        }

        $analysis->delete();

        return response()->json([
            'success' => true,
            'message' => 'Analysis deleted',
        ]);
    }
}
