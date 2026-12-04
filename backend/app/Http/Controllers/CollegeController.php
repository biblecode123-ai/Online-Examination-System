<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

use App\Models\College;
use Illuminate\Http\JsonResponse;

class CollegeController extends Controller
{
    /**
     * Get all colleges for dropdowns (unpaginated).
     */
    public function listAll(): JsonResponse
    {
        try {
            $colleges = Cache::rememberColleges();
            return response()->json($colleges);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to load colleges list',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    public function index(Request $request): JsonResponse
    {
        try {
            $perPage = min(max((int) $request->input('per_page', 10), 1), 100);
            $colleges = College::withCount('departments')->paginate($perPage); // eager:ok
            return response()->json([
                'success' => true,
                'data' => $colleges
            ])->header('Cache-Control', 'private, max-age=60');
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to load colleges',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    public function show($id): JsonResponse
    {
        try {
            $college = College::with('departments')->findOrFail($id);
            return response()->json([
                'success' => true,
                'data' => $college
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'College not found'
            ], 404);
        }
    }

    public function store(Request $request): JsonResponse
    {
        $request->validate([
            'name' => 'required|string|max:255',
            'abbreviation' => 'nullable|string|max:10',
        ]);

        try {
            $college = College::create($request->all());
            return response()->json([
                'success' => true,
                'message' => 'College created successfully',
                'data' => $college
            ], 201);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to create college',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    public function update(Request $request, $id): JsonResponse
    {
        $request->validate([
            'name' => 'sometimes|required|string|max:255',
            'abbreviation' => 'nullable|string|max:10',
        ]);

        try {
            $college = College::findOrFail($id);
            $college->update($request->all());
            return response()->json([
                'success' => true,
                'message' => 'College updated successfully',
                'data' => $college
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to update college',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    public function destroy($id): JsonResponse
    {
        try {
            $college = College::findOrFail($id);
            $college->delete();
            return response()->json([
                'success' => true,
                'message' => 'College deleted successfully'
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to delete college',
                'error' => $e->getMessage()
            ], 500);
        }
    }
}
