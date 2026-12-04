<?php

namespace App\Http\Controllers\Api\Curriculum;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PrescriptionController extends Controller
{
    public function weaknesses(Request $request): JsonResponse
    {
        return response()->json(['success' => true, 'data' => []]);
    }

    public function refreshWeaknesses(Request $request): JsonResponse
    {
        return response()->json(['success' => true, 'data' => []]);
    }

    public function generatePrescription(Request $request): JsonResponse
    {
        return response()->json(['success' => true, 'data' => null]);
    }

    public function latestPrescription(): JsonResponse
    {
        return response()->json(['success' => true, 'data' => null]);
    }

    public function prescriptionHistory(): JsonResponse
    {
        return response()->json(['success' => true, 'data' => []]);
    }

    public function showPrescription($id): JsonResponse
    {
        return response()->json(['success' => true, 'data' => null]);
    }

    public function markCompleted($id): JsonResponse
    {
        return response()->json(['success' => true, 'message' => 'Marked as completed']);
    }
}
