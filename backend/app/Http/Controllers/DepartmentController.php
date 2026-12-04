<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

use App\Models\Department;
use Illuminate\Http\JsonResponse;

class DepartmentController extends Controller
{
    /**
     * Get all departments for dropdowns (unpaginated).
     */
    public function listAll(): JsonResponse
    {
        try {
            $departments = Cache::rememberDepartments();
            return response()->json([
                'success' => true,
                'data' => $departments
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to load departments list',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    public function indexByCollege(Request $request, $collegeId): JsonResponse
    {
        try {
            $perPage = min(max((int) $request->input('per_page', 10), 1), 100);
            $departments = Department::where('college_id', $collegeId)->withCount('exams')->paginate($perPage); // eager:ok
            return response()->json($departments);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to load departments',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    public function index(Request $request): JsonResponse
    {
        try {
            $perPage = min(max((int) $request->input('per_page', 10), 1), 100);
            $departments = Department::with('college')->withCount('exams')->paginate($perPage);
            return response()->json($departments);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to load departments',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    public function show($id): JsonResponse
    {
        try {
            $department = Department::with(['college', 'exams'])->findOrFail($id);
            return response()->json([
                'success' => true,
                'data' => $department
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Department not found'
            ], 404);
        }
    }

    public function store(Request $request): JsonResponse
    {
        $request->validate([
            'college_id' => 'required|exists:colleges,id',
            'name' => 'required|string|max:255',
        ]);

        try {
            $department = Department::create($request->all());
            return response()->json([
                'success' => true,
                'message' => 'Department created successfully',
                'data' => $department
            ], 201);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to create department',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    public function update(Request $request, $id): JsonResponse
    {
        $request->validate([
            'college_id' => 'sometimes|required|exists:colleges,id',
            'name' => 'sometimes|required|string|max:255',
        ]);

        try {
            $department = Department::findOrFail($id);
            $department->update($request->all());
            return response()->json([
                'success' => true,
                'message' => 'Department updated successfully',
                'data' => $department
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to update department',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    public function destroy($id): JsonResponse
    {
        try {
            $department = Department::findOrFail($id);
            $department->delete();
            return response()->json([
                'success' => true,
                'message' => 'Department deleted successfully'
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to delete department',
                'error' => $e->getMessage()
            ], 500);
        }
    }
}
