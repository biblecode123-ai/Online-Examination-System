<?php

namespace App\Http\Controllers\Api\V1\Academic;

use App\Http\Controllers\Controller;
use App\Models\AcademicLevel;
use App\Models\AcademicSection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AcademicSectionController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $query = AcademicSection::with('academicLevel')->orderBy('name');

        if ($request->filled('academic_level_id')) {
            $query->where('academic_level_id', $request->academic_level_id);
        }
        if ($request->filled('is_active')) {
            $query->where('is_active', filter_var($request->is_active, FILTER_VALIDATE_BOOLEAN));
        }

        $sections = $query->get()->map(function ($s) {
            $s->enrolled_count = $s->activeEnrollmentCount();
            return $s;
        });

        return response()->json($sections);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'academic_level_id' => 'required|exists:academic_levels,id',
            'name' => 'required|string|max:255',
            'capacity' => 'nullable|integer|min:1',
            'is_active' => 'sometimes|boolean',
        ]);

        // Prevent duplicate active section names within same level
        $exists = AcademicSection::where('academic_level_id', $data['academic_level_id'])
            ->where('name', $data['name'])
            ->whereNull('deleted_at')
            ->where('is_active', true)
            ->exists();
        if ($exists) {
            return response()->json(['message' => 'Section name already exists for this level.'], 422);
        }

        $section = AcademicSection::create($data);

        return response()->json($section->load('academicLevel'), 201);
    }

    public function show(AcademicSection $academicSection): JsonResponse
    {
        $academicSection->enrolled_count = $academicSection->activeEnrollmentCount();
        return response()->json($academicSection->load('academicLevel'));
    }

    public function update(Request $request, AcademicSection $academicSection): JsonResponse
    {
        $data = $request->validate([
            'name' => 'sometimes|string|max:255',
            'capacity' => 'nullable|integer|min:1',
            'is_active' => 'sometimes|boolean',
        ]);

        if (isset($data['name']) && $data['name'] !== $academicSection->name) {
            $exists = AcademicSection::where('academic_level_id', $academicSection->academic_level_id)
                ->where('name', $data['name'])
                ->where('id', '!=', $academicSection->id)
                ->whereNull('deleted_at')
                ->where('is_active', true)
                ->exists();
            if ($exists) {
                return response()->json(['message' => 'Section name already exists for this level.'], 422);
            }
        }

        $academicSection->update($data);

        return response()->json($academicSection->fresh()->load('academicLevel'));
    }

    public function destroy(AcademicSection $academicSection): JsonResponse
    {
        $academicSection->delete();
        return response()->json(['message' => 'Section deleted.']);
    }

    public function students(AcademicSection $academicSection): JsonResponse
    {
        $students = $academicSection->enrollments()
            ->active()
            ->with('user')
            ->get()
            ->pluck('user');

        return response()->json($students);
    }
}
