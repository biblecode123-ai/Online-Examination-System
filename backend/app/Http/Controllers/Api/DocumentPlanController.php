<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\StudyMaterial;
use App\Services\DocumentPlanService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DocumentPlanController extends Controller
{
    public function __construct(
        protected DocumentPlanService $planService
    ) {}

    /**
     * Generate a study plan from a study material document.
     */
    public function generate(Request $request, int $materialId): JsonResponse
    {
        $material = StudyMaterial::findOrFail($materialId);

        $request->validate([
            'days' => 'nullable|integer|min:1|max:30',
            'title' => 'nullable|string|max:255',
        ]);

        $plan = $this->planService->generatePlanFromMaterial(
            material: $material,
            studentId: auth()->id(),
            days: $request->input('days', 7),
            title: $request->input('title'),
        );

        if (!$plan) {
            return response()->json([
                'success' => false,
                'message' => 'Could not generate plan. Ensure the document has extractable content.',
            ], 422);
        }

        return response()->json([
            'success' => true,
            'message' => 'Study plan generated from document',
            'data' => $plan,
        ], 201);
    }
}
