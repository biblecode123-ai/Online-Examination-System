<?php

namespace App\Http\Controllers;

use App\Http\Resources\StudentExamPreferenceResource;
use App\Models\StudentExamPreference;
use App\Models\User;
use App\Models\ExamCategory;
use App\Models\Department;
use App\Models\Topic;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class StudentExamPreferenceController extends Controller
{
    /**
     * Display a listing of the resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function index()
    {
        $examPreferences = StudentExamPreference::with(['student', 'category', 'department'])->orderBy('created_at', 'desc')->paginate(10);
        return StudentExamPreferenceResource::collection($examPreferences);
    }

    /**
     * Store a newly created resource in storage.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return \Illuminate\Http\Response
     */
    public function store(Request $request)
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
            return response()->json(['errors' => $validator->errors()], 422);
        }

        // Check if preference already exists for this student
        $existingPreference = StudentExamPreference::where('student_id', $request->student_id)
            ->first();

        if ($existingPreference) {
            return response()->json([
                'message' => 'Preference already exists for this student',
                'existing_preference' => new StudentExamPreferenceResource($existingPreference)
            ], 422);
        }

        $examPreference = StudentExamPreference::create($request->all());
        return new StudentExamPreferenceResource($examPreference);
    }

    /**
     * Display the specified resource.
     *
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function show($id)
    {
        $examPreference = StudentExamPreference::with(['student', 'category', 'department'])->findOrFail($id);
        return new StudentExamPreferenceResource($examPreference);
    }

    /**
     * Update the specified resource in storage.
     *
     * @param  \Illuminate\Http\Request  $request
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function update(Request $request, $id)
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
            return response()->json(['errors' => $validator->errors()], 422);
        }

        $examPreference = StudentExamPreference::findOrFail($id);
        $examPreference->update($request->all());
        
        return new StudentExamPreferenceResource($examPreference);
    }

    /**
     * Remove the specified resource from storage.
     *
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function destroy($id)
    {
        $examPreference = StudentExamPreference::findOrFail($id);
        $examPreference->delete();

        return response()->json(['message' => 'Student exam preference deleted successfully']);
    }

    /**
     * Get preferences for a specific student.
     *
     * @param  int  $studentId
     * @return \Illuminate\Http\Response
     */
    public function getStudentPreferences($studentId)
    {
        $validator = Validator::make(['student_id' => $studentId], [
            'student_id' => 'required|exists:users,id',
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }

        $examPreferences = StudentExamPreference::where('student_id', $studentId)
            ->with(['student', 'category', 'department'])
            ->orderBy('created_at', 'desc')
            ->paginate(10);

        return StudentExamPreferenceResource::collection($examPreferences);
    }

    /**
     * Get current authenticated user's preferences.
     * Secured endpoint - prevents IDOR vulnerability.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return \Illuminate\Http\Response
     */
    public function getMyPreferences(Request $request)
    {
        $user = $request->user();
        
        $examPreferences = StudentExamPreference::where('student_id', $user->id)
            ->with(['category', 'department'])
            ->orderBy('created_at', 'desc')
            ->paginate(10);

        return response()->json([
            'success' => true,
            'data' => StudentExamPreferenceResource::collection($examPreferences),
            'message' => 'Your exam preferences retrieved successfully'
        ]);
    }

    // Removed getByCategory and getByTopic as relationships/columns no longer exist

    /**
     * Get preferences by difficulty level.
     *
     * @param  string  $difficulty
     * @return \Illuminate\Http\Response
     */
    public function getByDifficulty($difficulty)
    {
        $validator = Validator::make(['preferred_difficulty' => $difficulty], [
            'preferred_difficulty' => 'required|in:easy,medium,hard',
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }

        $examPreferences = StudentExamPreference::where('preferred_difficulty', $difficulty)
            ->with(['student', 'category', 'department'])
            ->orderBy('created_at', 'desc')
            ->paginate(10);

        return StudentExamPreferenceResource::collection($examPreferences);
    }

    // Removed getByExamType as column no longer exists

    /**
     * Get preference statistics.
     *
     * @return \Illuminate\Http\Response
     */
    public function getStatistics()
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

        $averageTimeLimit = StudentExamPreference::whereNotNull('preferred_time_limit')->avg('preferred_time_limit');

        return response()->json([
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
     *
     * @param  int  $studentId
     * @return \Illuminate\Http\Response
     */
    public function getStudentSummary($studentId)
    {
        $validator = Validator::make(['student_id' => $studentId], [
            'student_id' => 'required|exists:users,id',
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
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

        return response()->json([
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
     * Get current authenticated user's preference summary.
     * Secured endpoint - prevents IDOR vulnerability.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return \Illuminate\Http\Response
     */
    public function getMySummary(Request $request)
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

        return response()->json([
            'success' => true,
            'data' => [
                'summary' => [
                    'total_preferences' => $totalPreferences,
                    'preferences_by_difficulty' => $preferencesByDifficulty,
                ],
                'recent_preferences' => StudentExamPreferenceResource::collection($recentPreferences),
            ],
            'message' => 'Your exam preference summary retrieved successfully'
        ]);
    }

    /**
     * Search preferences.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return \Illuminate\Http\Response
     */
    public function search(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'query' => 'required|string|min:2',
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }

        $examPreferences = StudentExamPreference::whereHas('student', function ($query) use ($request) {
                $query->where('name', 'like', '%' . $request->query . '%')
                    ->orWhere('email', 'like', '%' . $request->query . '%');
            })
            ->with(['student', 'category', 'department'])
            ->orderBy('created_at', 'desc')
            ->paginate(10);

        return StudentExamPreferenceResource::collection($examPreferences);
    }

    /**
     * Get dashboard overview.
     *
     * @return \Illuminate\Http\Response
     */
    public function getDashboardOverview()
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

        return response()->json([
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
