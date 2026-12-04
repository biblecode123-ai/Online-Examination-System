<?php

namespace App\Http\Controllers\Api\V1\Academic;

use App\Http\Controllers\Controller;
use App\Models\AcademicLevel;
use App\Models\Department;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AcademicLevelController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $query = AcademicLevel::with('department')->orderBy('display_order');

        if ($request->filled('department_id')) {
            $query->where('department_id', $request->department_id);
        }
        if ($request->filled('is_active')) {
            $query->where('is_active', filter_var($request->is_active, FILTER_VALIDATE_BOOLEAN));
        }

        return response()->json($query->get());
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'department_id' => 'nullable|exists:departments,id',
            'name' => 'required|string|max:255',
            'level_type' => 'sometimes|string|max:50',
            'program_type' => 'sometimes|nullable|string|max:50',
            'display_order' => 'sometimes|integer|min:0',
            'is_active' => 'sometimes|boolean',
        ]);

        $level = AcademicLevel::create($data);

        return response()->json($level->load('department'), 201);
    }

    public function show(AcademicLevel $academicLevel): JsonResponse
    {
        return response()->json($academicLevel->load(['department', 'sections']));
    }

    public function update(Request $request, AcademicLevel $academicLevel): JsonResponse
    {
        $data = $request->validate([
            'department_id' => 'sometimes|nullable|exists:departments,id',
            'name' => 'sometimes|string|max:255',
            'level_type' => 'sometimes|string|max:50',
            'program_type' => 'sometimes|nullable|string|max:50',
            'display_order' => 'sometimes|integer|min:0',
            'is_active' => 'sometimes|boolean',
        ]);

        $academicLevel->update($data);

        return response()->json($academicLevel->fresh()->load('department'));
    }

    public function destroy(AcademicLevel $academicLevel): JsonResponse
    {
        $academicLevel->delete();
        return response()->json(['message' => 'Academic level deleted.']);
    }
}
