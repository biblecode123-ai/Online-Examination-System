<?php

namespace App\Http\Controllers\Api\V1\Student;

use App\Http\Controllers\Api\V1\BaseController;
use App\Http\Resources\StudentExamPreferenceResource;
use App\Models\StudentExamPreference;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Validator;

class StudentExamPreferenceController extends BaseController
{
    /**
     * Display a listing of the resource.
     */
    public function index(): AnonymousResourceCollection
    {
        $examPreferences = StudentExamPreference::with(['student', 'category', 'department'])
            ->orderBy('created_at', 'desc')
            ->paginate(10);

        return StudentExamPreferenceResource::collection($examPreferences);
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'student_id' => 'required|exists:users,id',
            'category_id' => 'required|exists:exam_categories,id',
            'department_id' => 'nullable|exists:departments,id',
            'preferred_difficulty' => 'nullable|in:easy,medium,hard',
            'preferred_topics' => 'nullable|array',
            'preferred_topics.*' => 'integer|exists:topics,id',
            'preferred_time_limit' => 'nullable|integer|min:1|max:300',
            'notification_settings' => 'nullable|array',
        ]);

        if ($validator->fails()) {
            return $this->validationErrorResponse($validator->errors()->toArray());
        }

        $existingPreference = StudentExamPreference::where('student_id', $request->student_id)
            ->first();

        if ($existingPreference) {
            return $this->errorResponse('Preference already exists for this student', 422, [
                'existing_preference' => new StudentExamPreferenceResource($existingPreference),
            ]);
        }

        $examPreference = StudentExamPreference::create($request->all());

        return $this->createdResponse(new StudentExamPreferenceResource($examPreference));
    }

    /**
     * Display the specified resource.
     */
    public function show($id): JsonResponse
    {
        $examPreference = StudentExamPreference::with(['student', 'category', 'department'])->findOrFail($id);

        return $this->successResponse(new StudentExamPreferenceResource($examPreference));
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, $id): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'category_id' => 'nullable|exists:exam_categories,id',
            'department_id' => 'nullable|exists:departments,id',
            'preferred_difficulty' => 'nullable|in:easy,medium,hard',
            'preferred_topics' => 'nullable|array',
            'preferred_topics.*' => 'integer|exists:topics,id',
            'preferred_time_limit' => 'nullable|integer|min:1|max:300',
            'notification_settings' => 'nullable|array',
        ]);

        if ($validator->fails()) {
            return $this->validationErrorResponse($validator->errors()->toArray());
        }

        $examPreference = StudentExamPreference::findOrFail($id);
        $examPreference->update($request->all());

        return $this->successResponse(new StudentExamPreferenceResource($examPreference));
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy($id): JsonResponse
    {
        $examPreference = StudentExamPreference::findOrFail($id);
        $examPreference->delete();

        return $this->noContentResponse('Student exam preference deleted successfully');
    }

    /**
     * Get preferences for a specific student.
     */
    public function getStudentPreferences($studentId): JsonResponse
    {
        $validator = Validator::make(['student_id' => $studentId], [
            'student_id' => 'required|exists:users,id',
        ]);

        if ($validator->fails()) {
            return $this->validationErrorResponse($validator->errors()->toArray());
        }

        $examPreferences = StudentExamPreference::where('student_id', $studentId)
            ->with(['student', 'category', 'department'])
            ->orderBy('created_at', 'desc')
            ->paginate(10);

        return $this->successResponse(StudentExamPreferenceResource::collection($examPreferences));
    }

    /**
     * Get current authenticated user's preferences.
     */
    public function getMyPreferences(Request $request): JsonResponse
    {
        $user = $request->user();

        $examPreferences = StudentExamPreference::where('student_id', $user->id)
            ->with(['category', 'department'])
            ->orderBy('created_at', 'desc')
            ->paginate(10);

        return $this->successResponse(
            StudentExamPreferenceResource::collection($examPreferences),
            'Your exam preferences retrieved successfully'
        );
    }

    /**
     * Get preferences by difficulty level.
     */
    public function getByDifficulty($difficulty): JsonResponse
    {
        $validator = Validator::make(['preferred_difficulty' => $difficulty], [
            'preferred_difficulty' => 'required|in:easy,medium,hard',
        ]);

        if ($validator->fails()) {
            return $this->validationErrorResponse($validator->errors()->toArray());
        }

        $examPreferences = StudentExamPreference::where('preferred_difficulty', $difficulty)
            ->with(['student', 'category', 'department'])
            ->orderBy('created_at', 'desc')
            ->paginate(10);

        return $this->successResponse(StudentExamPreferenceResource::collection($examPreferences));
    }

    /**
     * Get preference statistics.
     */
    public function getStatistics(): JsonResponse
    {
        $totalPreferences = StudentExamPreference::count();

        $preferencesByDifficulty = StudentExamPreference::select('preferred_difficulty')
            ->selectRaw('COUNT(*) as count')
            ->groupBy('preferred_difficulty')
            ->paginate(10);

        $preferencesByStudent = StudentExamPreference::select('student_id')
            ->selectRaw('COUNT(*) as count')
            ->with(['student:id,name'])
            ->groupBy('student_id')
            ->limit(10)
            ->paginate(10);

        $averageTimeLimit = StudentExamPreference::whereNotNull('preferred_time_limit')
            ->avg('preferred_time_limit');

        return $this->successResponse([
            'total_preferences' => $totalPreferences,
            'preferences_by_difficulty' => $preferencesByDifficulty,
            'top_students_by_preferences' => $preferencesByStudent,
            'average_preferences' => [
                'average_time_limit' => round($averageTimeLimit, 2),
            ],
        ]);
    }

    /**
     * Get student preference summary.
     */
    public function getStudentSummary($studentId): JsonResponse
    {
        $validator = Validator::make(['student_id' => $studentId], [
            'student_id' => 'required|exists:users,id',
        ]);

        if ($validator->fails()) {
            return $this->validationErrorResponse($validator->errors()->toArray());
        }

        $student = User::findOrFail($studentId);

        $totalPreferences = StudentExamPreference::where('student_id', $studentId)->count();

        $preferencesByDifficulty = StudentExamPreference::where('student_id', $studentId)
            ->select('preferred_difficulty')
            ->selectRaw('COUNT(*) as count')
            ->groupBy('preferred_difficulty')
            ->paginate(10);

        $recentPreferences = StudentExamPreference::where('student_id', $studentId)
            ->with(['student', 'category', 'department'])
            ->orderBy('created_at', 'desc')
            ->limit(10)
            ->paginate(10);

        return $this->successResponse([
            'student' => [
                'id' => $student->id,
                'name' => $student->name,
                'email' => $student->email,
            ],
            'summary' => [
                'total_preferences' => $totalPreferences,
                'preferences_by_difficulty' => $preferencesByDifficulty,
            ],
            'recent_preferences' => StudentExamPreferenceResource::collection($recentPreferences),
        ]);
    }

    /**
     * Store preference for the current authenticated user.
     * Auto-sets student_id from the authenticated user to prevent IDOR.
     */
    public function storeMyPreference(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'category_id' => 'required|exists:exam_categories,id',
            'department_id' => 'nullable|exists:departments,id',
            'preferred_difficulty' => 'nullable|in:easy,medium,hard',
            'preferred_topics' => 'nullable|array',
            'preferred_topics.*' => 'integer|exists:topics,id',
            'preferred_time_limit' => 'nullable|integer|min:1|max:300',
            'notification_settings' => 'nullable|array',
        ]);

        if ($validator->fails()) {
            return $this->validationErrorResponse($validator->errors()->toArray());
        }

        $userId = $request->user()->id;

        // Check if preference already exists for this student
        $existingPreference = StudentExamPreference::where('student_id', $userId)->first();

        if ($existingPreference) {
            return $this->errorResponse('You already have an exam preference set. Use PUT to update it.', 422, [
                'existing_preference' => new StudentExamPreferenceResource($existingPreference),
            ]);
        }

        $data = $request->all();
        $data['student_id'] = $userId;

        $examPreference = StudentExamPreference::create($data);

        return $this->createdResponse(new StudentExamPreferenceResource($examPreference), 'Your exam preference created successfully');
    }

    /**
     * Update current authenticated user's preference.
     * Scopes to the authenticated user to prevent IDOR.
     */
    public function updateMyPreference(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'category_id' => 'nullable|exists:exam_categories,id',
            'department_id' => 'nullable|exists:departments,id',
            'preferred_difficulty' => 'nullable|in:easy,medium,hard',
            'preferred_topics' => 'nullable|array',
            'preferred_topics.*' => 'integer|exists:topics,id',
            'preferred_time_limit' => 'nullable|integer|min:1|max:300',
            'notification_settings' => 'nullable|array',
        ]);

        if ($validator->fails()) {
            return $this->validationErrorResponse($validator->errors()->toArray());
        }

        $examPreference = StudentExamPreference::where('student_id', $request->user()->id)->first();

        if (!$examPreference) {
            return $this->notFoundResponse('No exam preference found for your account. Create one first using POST.');
        }

        // Filter out student_id to prevent privilege escalation via IDOR
        $data = $request->all();
        unset($data['student_id']);
        $examPreference->update($data);

        return $this->successResponse(new StudentExamPreferenceResource($examPreference), 'Your exam preference updated successfully');
    }

    /**
     * Delete current authenticated user's preference.
     * Scopes to the authenticated user to prevent IDOR.
     */
    public function destroyMyPreference(Request $request): JsonResponse
    {
        $examPreference = StudentExamPreference::where('student_id', $request->user()->id)->first();

        if (!$examPreference) {
            return $this->notFoundResponse('No exam preference found for your account.');
        }

        $examPreference->delete();

        return $this->noContentResponse('Your exam preference deleted successfully');
    }

    /**
     * Get current authenticated user's preference summary.
     */
    public function getMySummary(Request $request): JsonResponse
    {
        $user = $request->user();

        $totalPreferences = StudentExamPreference::where('student_id', $user->id)->count();

        $preferencesByDifficulty = StudentExamPreference::where('student_id', $user->id)
            ->select('preferred_difficulty')
            ->selectRaw('COUNT(*) as count')
            ->groupBy('preferred_difficulty')
            ->paginate(10);

        $recentPreferences = StudentExamPreference::where('student_id', $user->id)
            ->with(['category', 'department'])
            ->orderBy('created_at', 'desc')
            ->limit(10)
            ->paginate(10);

        return $this->successResponse([
            'summary' => [
                'total_preferences' => $totalPreferences,
                'preferences_by_difficulty' => $preferencesByDifficulty,
            ],
            'recent_preferences' => StudentExamPreferenceResource::collection($recentPreferences),
        ], 'Your exam preference summary retrieved successfully');
    }

    /**
     * Search preferences.
     */
    public function search(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'query' => 'required|string|min:2',
        ]);

        if ($validator->fails()) {
            return $this->validationErrorResponse($validator->errors()->toArray());
        }

        $examPreferences = StudentExamPreference::whereHas('student', function ($query) use ($request) {
                $query->where('name', 'like', '%' . $request->query . '%')
                    ->orWhere('email', 'like', '%' . $request->query . '%');
            })
            ->with(['student', 'category', 'department'])
            ->orderBy('created_at', 'desc')
            ->paginate(10);

        return $this->successResponse(StudentExamPreferenceResource::collection($examPreferences));
    }

    /**
     * Get dashboard overview.
     */
    public function getDashboardOverview(): JsonResponse
    {
        $totalPreferences = StudentExamPreference::count();
        $todayPreferences = StudentExamPreference::whereDate('created_at', today())->count();

        $preferencesByDifficulty = StudentExamPreference::select('preferred_difficulty')
            ->selectRaw('COUNT(*) as count')
            ->groupBy('preferred_difficulty')
            ->paginate(10);

        $recentPreferences = StudentExamPreference::with(['student', 'category', 'department'])
            ->orderBy('created_at', 'desc')
            ->limit(10)
            ->paginate(10);

        $activeStudentsToday = StudentExamPreference::whereDate('created_at', today())
            ->distinct('student_id')
            ->count();

        return $this->successResponse([
            'overview' => [
                'total_preferences' => $totalPreferences,
                'today_preferences' => $todayPreferences,
                'active_students_today' => $activeStudentsToday,
            ],
            'preferences_by_difficulty' => $preferencesByDifficulty,
            'recent_preferences' => StudentExamPreferenceResource::collection($recentPreferences),
        ]);
    }
}
