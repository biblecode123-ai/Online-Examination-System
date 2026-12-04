<?php

namespace App\Http\Controllers\Api\V1\Department;

use App\Http\Controllers\Api\V1\BaseController;
use App\Models\Department;
use App\Services\PremiumEligibilityService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class DepartmentController extends BaseController
{
    /**
     * Get all departments for dropdowns (unpaginated).
     * Supports ?search= query parameter and ?category_id= filter.
     *
     * @return \Illuminate\Http\JsonResponse
     */
    public function listAll(Request $request): JsonResponse
    {
        try {
            $query = Department::with('examCategory')->orderBy('name', 'asc');

            if ($request->has('search') && $request->search !== '') {
                $search = $request->search;
                $query->where(function ($q) use ($search) {
                    $q->where('name', 'like', "%{$search}%")
                      ->orWhere('abbreviation', 'like', "%{$search}%");
                });
            }

            if ($request->has('category_id') && $request->category_id !== '') {
                $query->where('exam_category_id', $request->category_id);
            }

            $departments = $query->get();

            // Add category_label for frontend display
            $departments->transform(function ($dept) {
                $dept->category_label = $dept->examCategory?->slug === 'coc' ? 'COC' : null;
                return $dept;
            });

            return $this->successResponse($departments, 'Departments retrieved successfully');
        } catch (\Exception $e) {
            return $this->serverErrorResponse('Failed to load departments list');
        }
    }

    /**
     * Correlated subquery: distinct questions across this
     * department's non-deleted exams (the exam_questions pivot - the same
     * basis the student-facing exam listing uses, so the numbers reconcile).
     */
    private function questionsCountSql(): string
    {
        return '(select count(distinct `exam_questions`.`question_id`) from `exam_questions` inner join `exams` on `exams`.`id` = `exam_questions`.`exam_id`'
            . ' where `exams`.`department_id` = `departments`.`id` and `exams`.`deleted_at` is null)';
    }

    /**
     * GET /api/v1/departments/{id}/premium-eligibility
     *
     * Dynamic Premium availability for one department: how many AVAILABLE
     * (published, usable, assigned) questions it has, the configured
     * threshold, and the exact student-facing message when it is not there
     * yet. Nothing is hardcoded — both numbers come from config + database.
     */
    public function premiumEligibility($id): JsonResponse
    {
        $department = Department::find($id);

        if (! $department) {
            return $this->notFoundResponse('Department not found');
        }

        return $this->successResponse(
            PremiumEligibilityService::payload($department->id),
            'Premium eligibility retrieved successfully'
        );
    }

    /**
     * Get a paginated list of all departments.
     *
     * @return \Illuminate\Http\JsonResponse
     */
    public function index(): JsonResponse
    {
        try {
            $departments = Department::query()
                ->select('departments.*')
                ->selectRaw($this->questionsCountSql() . ' as questions_count')
                ->with(['college', 'examCategory'])
                ->withCount('exams')
                ->paginate(10);
            return $this->paginatedResponse($departments, 'Departments retrieved successfully');
        } catch (\Exception $e) {
            return $this->serverErrorResponse('Failed to load departments');
        }
    }

    /**
     * Get a paginated list of departments filtered by college.
     *
     * @param  int  $collegeId
     * @return \Illuminate\Http\JsonResponse
     */
    public function indexByCollege($collegeId): JsonResponse
    {
        try {
            $departments = Department::query()
                ->select('departments.*')
                ->selectRaw($this->questionsCountSql() . ' as questions_count')
                ->where('college_id', $collegeId)
                ->with('examCategory')
                ->withCount('exams')
                ->paginate(10);
            return $this->paginatedResponse($departments, 'Departments retrieved successfully');
        } catch (\Exception $e) {
            return $this->serverErrorResponse('Failed to load departments');
        }
    }

    /**
     * Get a single department by ID with its college and exams.
     *
     * @param  int  $id
     * @return \Illuminate\Http\JsonResponse
     */
    public function show($id): JsonResponse
    {
        try {
            $department = Department::query()
                ->select('departments.*')
                ->selectRaw($this->questionsCountSql() . ' as questions_count')
                ->with(['college', 'examCategory', 'exams'])
                ->withCount('exams')
                ->findOrFail($id);

            // Premium eligibility (dynamic): distinct available questions,
            // configured threshold, and the eligibility flag + message the
            // frontend uses to hide/disable the upgrade option.
            $premium = PremiumEligibilityService::payload($department->id);
            $department->premium_eligible = $premium['eligible'];
            $department->premium_available_questions = $premium['available_questions'];
            $department->premium_min_questions = $premium['min_questions'];
            $department->premium_message = $premium['message'];

            return $this->successResponse($department, 'Department retrieved successfully');
        } catch (\Exception $e) {
            return $this->notFoundResponse('Department not found');
        }
    }

    /**
     * Create a new department.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function store(Request $request): JsonResponse
    {
        $request->validate([
            'college_id' => 'required|exists:colleges,id',
            'name' => 'required|string|max:255',
            // Required on create: departments are always categorized (the
            // observer enforces the same invariant for non-HTTP writers).
            'exam_category_id' => 'required|integer|exists:exam_categories,id',
            'category_id' => 'sometimes|nullable|exists:exam_categories,id',
            'description' => 'sometimes|nullable|string',
        ]);

        try {
            $department = Department::create($this->departmentPayload($request));
            return $this->createdResponse($department->load('examCategory'), 'Department created successfully');
        } catch (ValidationException $e) {
            // The observer's invariant guard must surface as a 422, not a 500.
            throw $e;
        } catch (\Exception $e) {
            return $this->serverErrorResponse('Failed to create department');
        }
    }

    /**
     * Normalize the write payload: accept exam_category_id (canonical) with
     * category_id as an alias, and carry description where provided.
     */
    private function departmentPayload(Request $request): array
    {
        $data = $request->only(['name', 'abbreviation', 'college_id', 'exam_category_id', 'description']);

        if (!array_key_exists('exam_category_id', $data) || $data['exam_category_id'] === null) {
            if ($request->filled('category_id')) {
                $data['exam_category_id'] = $request->integer('category_id');
            }
        }

        // Explicit null clears the assignment; absent key leaves it untouched.
        if ($request->exists('exam_category_id') && $request->input('exam_category_id') === null && !$request->filled('category_id')) {
            $data['exam_category_id'] = null;
        }

        return $data;
    }

    /**
     * Update an existing department.
     *
     * @param  \Illuminate\Http\Request  $request
     * @param  int  $id
     * @return \Illuminate\Http\JsonResponse
     */
    public function update(Request $request, $id): JsonResponse
    {
        $request->validate([
            'college_id' => 'sometimes|required|exists:colleges,id',
            'name' => 'sometimes|required|string|max:255',
            // Required on update only when changing the category (an existing
            // department already has one); explicit null would strip the
            // category, which the invariant forbids. If provided it must be a
            // real category.
            'exam_category_id' => [
                $request->exists('exam_category_id') ? 'required' : 'sometimes',
                'nullable',
                'integer',
                'exists:exam_categories,id',
            ],
            'category_id' => 'sometimes|nullable|exists:exam_categories,id',
            'description' => 'sometimes|nullable|string',
        ]);

        try {
            $department = Department::findOrFail($id);
            $department->update($this->departmentPayload($request));
            $department->refresh()->load('examCategory');
            return $this->successResponse($department, 'Department updated successfully');
        } catch (ValidationException $e) {
            // The observer's invariant guard must surface as a 422, not a 500.
            throw $e;
        } catch (\Exception $e) {
            return $this->serverErrorResponse('Failed to update department');
        }
    }

    /**
     * Delete a department.
     *
     * @param  int  $id
     * @return \Illuminate\Http\JsonResponse
     */
    public function destroy($id): JsonResponse
    {
        try {
            $department = Department::findOrFail($id);
            $department->delete();
            return $this->noContentResponse('Department deleted successfully');
        } catch (\Exception $e) {
            return $this->serverErrorResponse('Failed to delete department');
        }
    }
}
