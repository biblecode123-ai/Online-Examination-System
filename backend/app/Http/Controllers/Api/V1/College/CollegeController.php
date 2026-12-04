<?php

namespace App\Http\Controllers\Api\V1\College;

use App\Http\Controllers\Api\V1\BaseController;
use App\Models\College;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CollegeController extends BaseController
{
    /**
     * Get all colleges for dropdowns (unpaginated).
     *
     * @return \Illuminate\Http\JsonResponse
     */
    public function listAll(): JsonResponse
    {
        try {
            $colleges = College::orderBy('name', 'asc')->get();
            return $this->successResponse($colleges, 'Colleges retrieved successfully');
        } catch (\Exception $e) {
            return $this->serverErrorResponse('Failed to load colleges list');
        }
    }

    /**
     * Get a paginated list of colleges.
     *
     * @return \Illuminate\Http\JsonResponse
     */
    public function index(): JsonResponse
    {
        try {
            $colleges = College::withCount('departments')->paginate(10); // eager:ok
            return $this->paginatedResponse($colleges, 'Colleges retrieved successfully');
        } catch (\Exception $e) {
            return $this->serverErrorResponse('Failed to load colleges');
        }
    }

    /**
     * Get a single college by ID with its departments.
     *
     * @param  int  $id
     * @return \Illuminate\Http\JsonResponse
     */
    public function show($id): JsonResponse
    {
        try {
            $college = College::with('departments')->findOrFail($id);
            return $this->successResponse($college, 'College retrieved successfully');
        } catch (\Exception $e) {
            return $this->notFoundResponse('College not found');
        }
    }

    /**
     * Create a new college.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function store(Request $request): JsonResponse
    {
        $request->validate([
            'name' => 'required|string|max:255',
            'abbreviation' => 'nullable|string|max:10',
        ]);

        try {
            $college = College::create($request->all());
            return $this->createdResponse($college, 'College created successfully');
        } catch (\Exception $e) {
            return $this->serverErrorResponse('Failed to create college');
        }
    }

    /**
     * Update an existing college.
     *
     * @param  \Illuminate\Http\Request  $request
     * @param  int  $id
     * @return \Illuminate\Http\JsonResponse
     */
    public function update(Request $request, $id): JsonResponse
    {
        $request->validate([
            'name' => 'sometimes|required|string|max:255',
            'abbreviation' => 'nullable|string|max:10',
        ]);

        try {
            $college = College::findOrFail($id);
            $college->update($request->all());
            return $this->successResponse($college, 'College updated successfully');
        } catch (\Exception $e) {
            return $this->serverErrorResponse('Failed to update college');
        }
    }

    /**
     * Delete a college.
     *
     * @param  int  $id
     * @return \Illuminate\Http\JsonResponse
     */
    public function destroy($id): JsonResponse
    {
        try {
            $college = College::findOrFail($id);
            $college->delete();
            return $this->noContentResponse('College deleted successfully');
        } catch (\Exception $e) {
            return $this->serverErrorResponse('Failed to delete college');
        }
    }
}
