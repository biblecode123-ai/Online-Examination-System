<?php

namespace App\Http\Controllers;

use App\Http\Resources\LeaderboardResource;
use App\Models\Leaderboard;
use App\Models\ExamAttempt;
use App\Models\User;
use App\Models\Exam;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\DB;

class LeaderboardController extends Controller
{
    /**
     * Display a listing of the resource.
     *
     * @return \Illuminate\Http\Resources\Json\AnonymousResourceCollection
     */
    public function index(): \Illuminate\Http\Resources\Json\AnonymousResourceCollection
    {
        $leaderboard = Leaderboard::whereHas('student', function ($query) {
                $query->where('is_premium', true);
            })
            ->with(['student'])
            ->orderBy('rank', 'asc')
            ->paginate(10);
        return LeaderboardResource::collection($leaderboard);
    }

    /**
     * Store a newly created resource in storage.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return LeaderboardResource|\Illuminate\Http\JsonResponse
     */
    public function store(Request $request): LeaderboardResource|\Illuminate\Http\JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'student_id' => 'required|exists:users,id',
            'exam_id' => 'nullable|exists:exams,id',
            'score' => 'required|numeric|min:0',
            'time_taken' => 'nullable|integer|min:0',
            'rank' => 'nullable|integer|min:1',
            'leaderboard_type' => 'nullable|string|max:50',
            'accuracy_rate' => 'nullable|numeric|min:0|max:100',
            'mode' => 'nullable|string|in:study,test,gaming,practice',
            'correct_answers' => 'nullable|integer|min:0',
            'total_questions' => 'nullable|integer|min:0',
            'wrong_answers' => 'nullable|integer|min:0',
            'skipped_answers' => 'nullable|integer|min:0',
            'participation_count' => 'nullable|integer|min:1',
            'average_score' => 'nullable|numeric|min:0',
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }

        $leaderboard = Leaderboard::create($request->all());
        return new LeaderboardResource($leaderboard);
    }

    /**
     * Display the specified resource.
     *
     * @param  int  $id
     * @return LeaderboardResource
     */
    public function show($id): LeaderboardResource
    {
        $leaderboard = Leaderboard::with(['student', 'exam'])->findOrFail($id);
        return new LeaderboardResource($leaderboard);
    }

    /**
     * Update the specified resource in storage.
     *
     * @param  \Illuminate\Http\Request  $request
     * @param  int  $id
     * @return LeaderboardResource|\Illuminate\Http\JsonResponse
     */
    public function update(Request $request, $id): LeaderboardResource|\Illuminate\Http\JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'student_id' => 'sometimes|required|exists:users,id',
            'exam_id' => 'nullable|exists:exams,id',
            'score' => 'sometimes|required|numeric|min:0',
            'time_taken' => 'nullable|integer|min:0',
            'rank' => 'nullable|integer|min:1',
            'leaderboard_type' => 'nullable|string|max:50',
            'accuracy_rate' => 'nullable|numeric|min:0|max:100',
            'mode' => 'nullable|string|in:study,test,gaming,practice',
            'correct_answers' => 'nullable|integer|min:0',
            'total_questions' => 'nullable|integer|min:0',
            'wrong_answers' => 'nullable|integer|min:0',
            'skipped_answers' => 'nullable|integer|min:0',
            'participation_count' => 'nullable|integer|min:1',
            'average_score' => 'nullable|numeric|min:0',
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }

        $leaderboard = Leaderboard::findOrFail($id);
        $leaderboard->update($request->all());

        return new LeaderboardResource($leaderboard);
    }

    /**
     * Remove the specified resource from storage.
     *
     * @param  int  $id
     * @return \Illuminate\Http\JsonResponse
     */
    public function destroy($id): \Illuminate\Http\JsonResponse
    {
        $leaderboard = Leaderboard::findOrFail($id);
        $leaderboard->delete();

        return response()->json(['message' => 'Leaderboard entry deleted successfully']);
    }

    /**
     * Get daily leaderboard.
     *
     * @return \Illuminate\Http\Resources\Json\AnonymousResourceCollection
     */
    public function getDailyLeaderboard(Request $request): \Illuminate\Http\Resources\Json\AnonymousResourceCollection
    {
        $perPage = 10;
        // Scope to the current window — a "daily" board shows today's rows only.
        $dailyLeaderboard = Leaderboard::where('leaderboard_type', 'daily')
            ->inPeriod(now()->startOfDay(), now()->endOfDay())
            ->whereHas('student', function ($query) {
                $query->where('is_premium', true);
            })
            ->with(['student'])
            ->orderBy('score', 'desc')
            ->orderBy('time_taken', 'asc')
            ->paginate($perPage);

        $dailyLeaderboard->getCollection()->transform(function ($entry, $index) use ($dailyLeaderboard, $perPage) {
            $entry->rank = ($dailyLeaderboard->currentPage() - 1) * $perPage + $index + 1;
            return $entry;
        });

        return LeaderboardResource::collection($dailyLeaderboard);
    }

    /**
     * Get weekly leaderboard.
     *
     * @return \Illuminate\Http\Resources\Json\AnonymousResourceCollection
     */
    public function getWeeklyLeaderboard(Request $request): \Illuminate\Http\Resources\Json\AnonymousResourceCollection
    {
        $perPage = 10;
        $weeklyLeaderboard = Leaderboard::where('leaderboard_type', 'weekly')
            ->inPeriod(now()->startOfWeek(), now()->endOfWeek())
            ->whereHas('student', function ($query) {
                $query->where('is_premium', true);
            })
            ->with(['student'])
            ->orderBy('score', 'desc')
            ->orderBy('time_taken', 'asc')
            ->paginate($perPage);

        $weeklyLeaderboard->getCollection()->transform(function ($entry, $index) use ($weeklyLeaderboard, $perPage) {
            $entry->rank = ($weeklyLeaderboard->currentPage() - 1) * $perPage + $index + 1;
            return $entry;
        });

        return LeaderboardResource::collection($weeklyLeaderboard);
    }

    /**
     * Get monthly leaderboard.
     *
     * @return \Illuminate\Http\Resources\Json\AnonymousResourceCollection
     */
    public function getMonthlyLeaderboard(Request $request): \Illuminate\Http\Resources\Json\AnonymousResourceCollection
    {
        $perPage = 10;
        $monthlyLeaderboard = Leaderboard::where('leaderboard_type', 'monthly')
            ->inPeriod(now()->startOfMonth(), now()->endOfMonth())
            ->whereHas('student', function ($query) {
                $query->where('is_premium', true);
            })
            ->with(['student'])
            ->orderBy('score', 'desc')
            ->orderBy('time_taken', 'asc')
            ->paginate($perPage);

        $monthlyLeaderboard->getCollection()->transform(function ($entry, $index) use ($monthlyLeaderboard, $perPage) {
            $entry->rank = ($monthlyLeaderboard->currentPage() - 1) * $perPage + $index + 1;
            return $entry;
        });

        return LeaderboardResource::collection($monthlyLeaderboard);
    }

    /**
     * Get yearly leaderboard.
     *
     * @return \Illuminate\Http\Resources\Json\AnonymousResourceCollection
     */
    public function getYearlyLeaderboard(Request $request): \Illuminate\Http\Resources\Json\AnonymousResourceCollection
    {
        $perPage = 10;
        $yearlyLeaderboard = Leaderboard::where('leaderboard_type', 'yearly')
            ->inPeriod(now()->startOfYear(), now()->endOfYear())
            ->whereHas('student', function ($query) {
                $query->where('is_premium', true);
            })
            ->with(['student'])
            ->orderBy('score', 'desc')
            ->orderBy('time_taken', 'asc')
            ->paginate($perPage);

        $yearlyLeaderboard->getCollection()->transform(function ($entry, $index) use ($yearlyLeaderboard, $perPage) {
            $entry->rank = ($yearlyLeaderboard->currentPage() - 1) * $perPage + $index + 1;
            return $entry;
        });

        return LeaderboardResource::collection($yearlyLeaderboard);
    }

    /**
     * Get all-time leaderboard.
     *
     * @return \Illuminate\Http\Resources\Json\AnonymousResourceCollection
     */
    public function getAllTimeLeaderboard(Request $request): \Illuminate\Http\Resources\Json\AnonymousResourceCollection
    {
        $perPage = 10;
        $allTimeLeaderboard = Leaderboard::where('leaderboard_type', 'lifetime')
            ->whereHas('student', function ($query) {
                $query->where('is_premium', true);
            })
            ->with(['student'])
            ->orderBy('score', 'desc')
            ->orderBy('time_taken', 'asc')
            ->paginate($perPage);

        $allTimeLeaderboard->getCollection()->transform(function ($entry, $index) use ($allTimeLeaderboard, $perPage) {
            $entry->rank = ($allTimeLeaderboard->currentPage() - 1) * $perPage + $index + 1;
            return $entry;
        });

        return LeaderboardResource::collection($allTimeLeaderboard);
    }

    /**
     * Get exam-specific leaderboard.
     *
     * @param  int  $examId
     * @return \Illuminate\Http\Resources\Json\AnonymousResourceCollection|\Illuminate\Http\JsonResponse
     */
    public function getExamLeaderboard(Request $request, $examId): \Illuminate\Http\Resources\Json\AnonymousResourceCollection|\Illuminate\Http\JsonResponse
    {
        $validator = Validator::make(['exam_id' => $examId], [
            'exam_id' => 'required|exists:exams,id',
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }

        $perPage = 10;
        $examLeaderboard = Leaderboard::where('leaderboard_type', 'exam_specific')
            ->where('exam_id', $examId)
            ->whereHas('student', function ($query) {
                $query->where('is_premium', true);
            })
            ->with(['student', 'exam'])
            ->orderBy('score', 'desc')
            ->orderBy('time_taken', 'asc')
            ->paginate($perPage);

        $examLeaderboard->getCollection()->transform(function ($entry, $index) use ($examLeaderboard, $perPage) {
            $entry->rank = ($examLeaderboard->currentPage() - 1) * $perPage + $index + 1;
            return $entry;
        });

        return LeaderboardResource::collection($examLeaderboard);
    }

    /**
     * Get user's position in leaderboards.
     *
     * @param  int  $userId
     * @return \Illuminate\Http\JsonResponse
     */
    public function getUserPositions($userId): \Illuminate\Http\JsonResponse
    {
        $validator = Validator::make(['user_id' => $userId], [
            'user_id' => 'required|exists:users,id',
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }

        $userPositions = [];

        // 'lifetime' is the canonical all-time type; 'all_time' never matched.
        $leaderboardTypes = ['daily', 'weekly', 'monthly', 'lifetime'];
        foreach ($leaderboardTypes as $type) {
            $position = Leaderboard::where('leaderboard_type', $type)
                ->where('score', '>', function ($query) use ($userId, $type) {
                $query->select('score')
                    ->from('leaderboards')
                    ->where('student_id', $userId)
                    ->where('leaderboard_type', $type);
            })
                ->count() + 1;

            $userEntry = Leaderboard::where('leaderboard_type', $type)
                ->where('student_id', $userId)
                ->first();

            $userPositions[$type] = [
                'position' => $position,
                'entry' => $userEntry ? new LeaderboardResource($userEntry) : null,
            ];
        }

        return response()->json($userPositions);
    }

    /**
     * Generate leaderboard from exam attempts.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function generateFromExamAttempts(Request $request): \Illuminate\Http\JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'exam_id' => 'required|exists:exams,id',
            'leaderboard_type' => 'required|in:daily,weekly,monthly,all_time,exam_specific',
            'mode' => 'nullable|string|in:study,test,gaming,practice',
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }

        // Clear existing entries for this type and exam
        Leaderboard::where('leaderboard_type', $request->leaderboard_type)
            ->when($request->leaderboard_type === 'exam_specific', function ($query) use ($request) {
            return $query->where('exam_id', $request->exam_id);
        })
            ->delete();

        // Get exam attempts for premium students and create leaderboard entries
        $examAttempts = ExamAttempt::where('exam_id', $request->exam_id)
            ->where('status', 'completed')
            ->whereHas('student', function ($query) {
                $query->where('is_premium', true);
            })
            ->with('student')
            ->get();

        $leaderboardEntries = [];
        $rank = 1;

        foreach ($examAttempts as $attempt) {
            // Calculate accuracy rate from exam attempt data
            $totalQuestions = $attempt->total_questions ?? 0;
            $correctAnswers = $attempt->correct_answers ?? 0;
            $accuracyRate = $totalQuestions > 0 ? round(($correctAnswers / $totalQuestions) * 100, 2) : 0;

            $leaderboardEntry = Leaderboard::create([
                'student_id' => $attempt->student_id,
                'exam_id' => $request->exam_id,
                'score' => $attempt->score,
                'time_taken' => $attempt->time_taken,
                'rank' => $rank++,
                'mode' => $request->input('mode', $attempt->mode ?? 'practice'),
                'leaderboard_type' => $request->leaderboard_type,
                'correct_answers' => $correctAnswers,
                'total_questions' => $totalQuestions,
                'wrong_answers' => $attempt->wrong_answers ?? 0,
                'skipped_answers' => $attempt->skipped_answers ?? 0,
                'accuracy_rate' => $accuracyRate,
            ]);

            $leaderboardEntries[] = new LeaderboardResource($leaderboardEntry);
        }

        return response()->json([
            'message' => 'Leaderboard generated successfully',
            'entries' => $leaderboardEntries,
            'total_entries' => count($leaderboardEntries),
        ]);
    }

    /**
     * Get leaderboard statistics.
     *
     * @return \Illuminate\Http\JsonResponse
     */
    public function getStatistics(): \Illuminate\Http\JsonResponse
    {
        $totalEntries = Leaderboard::whereHas('student', function ($query) {
                $query->where('is_premium', true);
            })->count();
        $entriesByType = Leaderboard::select('leaderboard_type')
            ->selectRaw('COUNT(*) as count')
            ->groupBy('leaderboard_type')
            ->paginate(10);

        $topPerformers = Leaderboard::with(['student'])
            ->orderBy('score', 'desc')
            ->limit(10)
            ->get();

        $averageScore = Leaderboard::avg('score');
        $averageTime = Leaderboard::avg('time_taken');

        return response()->json([
            'total_entries' => $totalEntries,
            'entries_by_type' => $entriesByType,
            'top_performers' => LeaderboardResource::collection($topPerformers),
            'average_score' => round($averageScore ?? 0, 2),
            'average_time' => round($averageTime ?? 0, 2),
        ]);
    }

    /**
     * Get leaderboard by date range.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return \Illuminate\Http\Resources\Json\AnonymousResourceCollection|\Illuminate\Http\JsonResponse
     */
    public function getByDateRange(Request $request): \Illuminate\Http\Resources\Json\AnonymousResourceCollection|\Illuminate\Http\JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'start_date' => 'required|date',
            'end_date' => 'required|date|after_or_equal:start_date',
            'leaderboard_type' => 'nullable|in:daily,weekly,monthly,all_time,exam_specific',
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }

        $perPage = min(max((int) $request->input('per_page', 20), 1), 100);

        $query = Leaderboard::with(['student'])
            ->whereHas('student', function ($query) {
                $query->where('is_premium', true);
            })
            ->whereBetween('created_at', [$request->start_date, $request->end_date]);

        if ($request->has('leaderboard_type')) {
            $query->where('leaderboard_type', $request->leaderboard_type);
        }

        $leaderboard = $query->orderBy('score', 'desc')
            ->orderBy('time_taken', 'asc')
            ->paginate($perPage);

        $leaderboard->getCollection()->transform(function ($entry, $index) use ($leaderboard, $perPage) {
            $entry->rank = ($leaderboard->currentPage() - 1) * $perPage + $index + 1;
            return $entry;
        });

        return LeaderboardResource::collection($leaderboard);
    }

    /**
     * Get top N performers.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return \Illuminate\Http\Resources\Json\AnonymousResourceCollection|\Illuminate\Http\JsonResponse
     */
    public function getTopPerformers(Request $request): \Illuminate\Http\Resources\Json\AnonymousResourceCollection|\Illuminate\Http\JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'limit' => 'nullable|integer|min:1|max:100',
            'leaderboard_type' => 'nullable|in:daily,weekly,monthly,all_time,exam_specific',
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }

        $limit = $request->get('limit', 10);
        $query = Leaderboard::with(['student'])
            ->whereHas('student', function ($query) {
                $query->where('is_premium', true);
            });

        if ($request->has('leaderboard_type')) {
            $query->where('leaderboard_type', $request->leaderboard_type);
        }

        $topPerformers = $query->orderBy('score', 'desc')
            ->orderBy('time_taken', 'asc')
            ->limit($limit)
            ->get()
            ->map(function ($entry, $index) {
            $entry->rank = $index + 1;
            return $entry;
        });

        return LeaderboardResource::collection($topPerformers);
    }

    /**
     * Get paginated and ranked leaderboard with proper tie handling.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function getRankedLeaderboard(Request $request): \Illuminate\Http\JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'leaderboard_type' => 'required|in:daily,weekly,monthly,all_time,exam_specific',
            'exam_id' => 'nullable|exists:exams,id',
            'page' => 'nullable|integer|min:1',
            'per_page' => 'nullable|integer|min:1|max:100',
            'include_user_rank' => 'nullable|boolean',
            'user_id' => 'nullable|exists:users,id',
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }

        $type = $request->input('leaderboard_type');
        $examId = $request->input('exam_id');
        $page = $request->input('page', 1);
        $perPage = $request->input('per_page', 10);
        $includeUserRank = $request->boolean('include_user_rank', false);
        $userId = $request->input('user_id');

        // Build base query with eager loading and premium filter
        $query = Leaderboard::with(['student', 'exam'])
            ->whereHas('student', function ($query) {
                $query->where('is_premium', true);
            })
            ->where('leaderboard_type', $type);

        // Filter by exam if exam_specific type
        if ($type === 'exam_specific' && $examId) {
            $query->where('exam_id', $examId);
        }

        // Get total count before pagination
        $totalCount = $query->count();

        // Get paginated results ordered by score (desc) then time (asc)
        $entries = $query->orderBy('score', 'desc')
            ->orderBy('time_taken', 'asc')
            ->skip(($page - 1) * $perPage)
            ->take($perPage)
            ->get();

        // Calculate ranks with proper tie handling
        $entries = $this->calculateRanksWithTies($entries);

        // Get user's rank if requested
        $userRank = null;
        if ($includeUserRank && $userId) {
            $userRank = $this->getUserRankInLeaderboard($type, $userId, $examId);
        }

        return response()->json([
            'success' => true,
            'data' => LeaderboardResource::collection($entries),
            'meta' => [
                'current_page' => $page,
                'per_page' => $perPage,
                'total' => $totalCount,
                'total_pages' => ceil($totalCount / $perPage),
                'leaderboard_type' => $type,
                'exam_id' => $examId,
            ],
            'user_rank' => $userRank,
        ]);
    }

    /**
     * Calculate ranks with proper tie handling.
     * Users with the same score and time get the same rank.
     * The next rank skips accordingly (e.g., 1, 2, 2, 4).
     *
     * @param  \Illuminate\Database\Eloquent\Collection  $entries
     * @return \Illuminate\Database\Eloquent\Collection
     */
    private function calculateRanksWithTies($entries)
    {
        $rank = 1;
        $prevScore = null;
        $prevTime = null;
        $position = 0;

        return $entries->map(function ($entry) use (&$rank, &$prevScore, &$prevTime, &$position) {
            $position++;

            // Check for tie (same score and time)
            if ($prevScore !== null &&
            $entry->score == $prevScore &&
            $entry->time_taken == $prevTime) {
                // Same as previous - use same rank
                $entry->calculated_rank = $rank;
            }
            else {
                // New rank
                $rank = $position;
                $entry->calculated_rank = $rank;
            }

            $prevScore = $entry->score;
            $prevTime = $entry->time_taken;

            return $entry;
        });
    }

    /**
     * Get a specific user's rank in a leaderboard.
     *
     * @param  string  $type
     * @param  int  $userId
     * @param  int|null  $examId
     * @return array|null
     */
    private function getUserRankInLeaderboard(string $type, int $userId, ?int $examId = null): ?array
    {
        $query = Leaderboard::where('leaderboard_type', $type)
            ->where('student_id', $userId);

        if ($type === 'exam_specific' && $examId) {
            $query->where('exam_id', $examId);
        }

        $userEntry = $query->orderBy('score', 'desc')
            ->orderBy('time_taken', 'asc')
            ->first();

        if (!$userEntry) {
            return null;
        }

        // Calculate how many users have a better score
        $betterCount = Leaderboard::where('leaderboard_type', $type)
            ->when($type === 'exam_specific' && $examId, function ($q) use ($examId) {
            return $q->where('exam_id', $examId);
        })
            ->where(function ($q) use ($userEntry) {
            $q->where('score', '>', $userEntry->score)
                ->orWhere(function ($q2) use ($userEntry) {
                $q2->where('score', '=', $userEntry->score)
                    ->where('time_taken', '<', $userEntry->time_taken);
            }
            );
        })
            ->count();

        return [
            'rank' => $betterCount + 1,
            'score' => $userEntry->score,
            'time_taken' => $userEntry->time_taken,
            'entry_id' => $userEntry->id,
        ];
    }

    /**
     * Get detailed leaderboard statistics.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function getLeaderboardStats(Request $request): \Illuminate\Http\JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'leaderboard_type' => 'nullable|in:daily,weekly,monthly,all_time,exam_specific',
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }

        $type = $request->input('leaderboard_type');

        $baseQuery = Leaderboard::whereHas('student', function ($query) {
                $query->where('is_premium', true);
            });

        if ($type) {
            $baseQuery->where('leaderboard_type', $type);
        }

        // Single aggregate query for all basic statistics
        $aggregate = (clone $baseQuery)->selectRaw('
            COUNT(*) as total_entries,
            AVG(score) as average_score,
            AVG(time_taken) as average_time,
            MAX(score) as highest_score,
            MIN(score) as lowest_score,
            AVG(accuracy_rate) as average_accuracy
        ')->first();

        $stats = [
            'total_entries' => $aggregate->total_entries,
            'average_score' => round($aggregate->average_score ?? 0, 2),
            'average_time' => round($aggregate->average_time ?? 0, 0),
            'highest_score' => $aggregate->highest_score ?? 0,
            'lowest_score' => $aggregate->lowest_score ?? 0,
            'average_accuracy' => round($aggregate->average_accuracy ?? 0, 2),
        ];

        // Entries by type
        $byType = Leaderboard::select('leaderboard_type')
            ->selectRaw('COUNT(*) as count')
            ->selectRaw('AVG(score) as avg_score')
            ->selectRaw('MAX(score) as max_score')
            ->selectRaw('MIN(score) as min_score')
            ->groupBy('leaderboard_type')
            ->get();

        // Top performers with proper rank calculation
        $topPerformers = Leaderboard::with(['student:id,name,email'])
            ->when($type, function ($q) use ($type) {
            return $q->where('leaderboard_type', $type);
        })
            ->orderBy('score', 'desc')
            ->orderBy('time_taken', 'asc')
            ->limit(10)
            ->get();

        // Calculate ranks for top performers
        $topPerformers = $this->calculateRanksWithTies($topPerformers);

        // User participation stats
        $uniqueUsers = Leaderboard::distinct('student_id')->count('student_id');

        return response()->json([
            'success' => true,
            'statistics' => $stats,
            'by_type' => $byType,
            'top_performers' => LeaderboardResource::collection($topPerformers),
            'unique_participants' => $uniqueUsers,
        ]);
    }

    /**
     * Get exam-specific leaderboard with full details.
     *
     * @param  int  $examId
     * @param  \Illuminate\Http\Request  $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function getExamLeaderboardWithDetails(int $examId, Request $request): \Illuminate\Http\JsonResponse
    {
        $validator = Validator::make(['exam_id' => $examId], [
            'exam_id' => 'required|exists:exams,id',
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }

        $page = $request->input('page', 1);
        $perPage = $request->input('per_page', 10);

        // Get exam details
        $exam = Exam::findOrFail($examId);

        // Build query with eager loading and premium filter
        $query = Leaderboard::with(['student:id,name,email,avatar'])
            ->whereHas('student', function ($query) {
                $query->where('is_premium', true);
            })
            ->where('leaderboard_type', 'exam_specific')
            ->where('exam_id', $examId);

        $totalCount = $query->count();

        $entries = $query->orderBy('score', 'desc')
            ->orderBy('time_taken', 'asc')
            ->skip(($page - 1) * $perPage)
            ->take($perPage)
            ->get();

        $entries = $this->calculateRanksWithTies($entries);

        return response()->json([
            'success' => true,
            'exam' => [
                'id' => $exam->id,
                'exam_title' => $exam->title ?? $exam->exam_title,
                'category_id' => $exam->category_id,
            ],
            'data' => LeaderboardResource::collection($entries),
            'meta' => [
                'current_page' => $page,
                'per_page' => $perPage,
                'total' => $totalCount,
                'total_pages' => ceil($totalCount / $perPage),
            ],
        ]);
    }

    /**
     * Generate or update leaderboard for a specific period.
     * Calculates aggregated statistics from exam attempts.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function generateLeaderboard(Request $request): \Illuminate\Http\JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'leaderboard_type' => 'required|in:daily,weekly,monthly,yearly,lifetime',
            'period_date' => 'nullable|date',
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }

        $type = $request->input('leaderboard_type');
        $periodDate = $request->input('period_date', now());

        // Determine date range based on type
        $startDate = $this->getStartDateForType($type, $periodDate);
        $endDate = $this->getEndDateForType($type, $periodDate);

        // Get all exam attempts for premium students within the period
        $attempts = ExamAttempt::whereBetween('created_at', [$startDate, $endDate])
            ->where('status', 'completed')
            ->whereHas('student', function ($query) {
                $query->where('is_premium', true);
            })
            ->get();

        // Group by student and aggregate
        $studentStats = [];
        foreach ($attempts as $attempt) {
            $studentId = $attempt->student_id;
            if (!isset($studentStats[$studentId])) {
                $studentStats[$studentId] = [
                    'student_id' => $studentId,
                    'total_score' => 0,
                    'participation_count' => 0,
                    'total_correct' => 0,
                    'total_wrong' => 0,
                    'total_skipped' => 0,
                    'total_questions' => 0,
                    'total_time_taken' => 0,
                    'best_score' => 0,
                ];
            }

            $studentStats[$studentId]['total_score'] += $attempt->score;
            $studentStats[$studentId]['participation_count']++;
            $studentStats[$studentId]['total_correct'] += $attempt->correct_answers;
            $studentStats[$studentId]['total_wrong'] += $attempt->wrong_answers;
            $studentStats[$studentId]['total_skipped'] += $attempt->skipped_answers;
            $studentStats[$studentId]['total_questions'] += $attempt->total_questions;
            $studentStats[$studentId]['total_time_taken'] += $attempt->time_taken;
            $studentStats[$studentId]['best_score'] = max($studentStats[$studentId]['best_score'], $attempt->score);
        }

        // Calculate final metrics and create/update leaderboard entries
        $leaderboardEntries = [];
        foreach ($studentStats as $studentId => $stats) {
            $totalQuestions = $stats['total_questions'];
            $correctAnswers = $stats['total_correct'];
            $wrongAnswers = $stats['total_wrong'];
            $skippedAnswers = $stats['total_skipped'];
            $participationCount = $stats['participation_count'];
            
            // Calculate averages
            $averageScore = $participationCount > 0 ? $stats['total_score'] / $participationCount : 0;
            $averageCorrect = $participationCount > 0 ? $correctAnswers / $participationCount : 0;
            $averageTime = $participationCount > 0 ? $stats['total_time_taken'] / $participationCount : 0;
            
            // Calculate accuracy rate
            $accuracyRate = $totalQuestions > 0 ? ($correctAnswers / $totalQuestions) * 100 : 0;

            // Create or update leaderboard entry
            $entry = Leaderboard::updateOrCreate(
                [
                    'student_id' => $studentId,
                    'leaderboard_type' => $type,
                ],
                [
                    'score' => $stats['total_score'],
                    'rank' => 0, // Will be calculated after sorting
                    'time_taken' => $averageTime,
                    'accuracy_rate' => $accuracyRate,
                    'correct_answers' => $correctAnswers,
                    'wrong_answers' => $wrongAnswers,
                    'skipped_answers' => $skippedAnswers,
                    'total_questions' => $totalQuestions,
                    'participation_count' => $participationCount,
                    'average_score' => $averageScore,
                    'period_start' => $startDate,
                    'period_end' => $endDate,
                ]
            );

            $leaderboardEntries[] = $entry;
        }

        // Sort by score and assign ranks using bulk update
        $sortedEntries = collect($leaderboardEntries)->sortByDesc('score');
        $caseParts = [];
        $rank = 1;
        $sortedIds = [];
        foreach ($sortedEntries as $entry) {
            $caseParts[] = "WHEN id = {$entry->id} THEN {$rank}";
            $sortedIds[] = $entry->id;
            $rank++;
        }
        if (!empty($sortedIds)) {
            $caseExpr = DB::raw('CASE ' . implode(' ', $caseParts) . ' END');
            Leaderboard::whereIn('id', $sortedIds)->update(['rank' => $caseExpr]);
        }

        return response()->json([
            'message' => 'Leaderboard generated successfully',
            'leaderboard_type' => $type,
            'period_start' => $startDate->toDateString(),
            'period_end' => $endDate->toDateString(),
            'total_participants' => count($studentStats),
        ]);
    }

    /**
     * Get detailed user statistics for a specific leaderboard type.
     *
     * @param  int  $userId
     * @param  \Illuminate\Http\Request  $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function getUserStatistics(int $userId, Request $request): \Illuminate\Http\JsonResponse
    {
        $validator = Validator::make(
            ['user_id' => $userId] + $request->all(),
            [
                'user_id' => 'required|exists:users,id',
                'leaderboard_type' => 'nullable|in:daily,weekly,monthly,yearly,lifetime',
            ]
        );

        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }

        $type = $request->input('leaderboard_type', 'lifetime');

        // Get the user's leaderboard entry for this type
        $leaderboardEntry = Leaderboard::where('student_id', $userId)
            ->where('leaderboard_type', $type)
            ->first();

        // Get user's exam attempts
        $query = ExamAttempt::where('user_id', $userId)
            ->where('status', 'completed');


        // Filter by period if not lifetime
        if ($type !== 'lifetime') {
            $startDate = $this->getStartDateForType($type, now());
            $endDate = $this->getEndDateForType($type, now());
            $query->whereBetween('created_at', [$startDate, $endDate]);
        }

        $attempts = $query->get();

        // Calculate statistics
        $totalAttempts = $attempts->count();
        $totalScore = $attempts->sum('score');
        $totalCorrect = $attempts->sum('correct_answers');
        $totalWrong = $attempts->sum('wrong_answers');
        $totalSkipped = $attempts->sum('skipped_answers');
        $totalQuestions = $attempts->sum('total_questions');
        $totalTime = $attempts->sum('time_taken');

        // Calculate averages
        $averageScore = $totalAttempts > 0 ? $totalScore / $totalAttempts : 0;
        $averageCorrect = $totalAttempts > 0 ? $totalCorrect / $totalAttempts : 0;
        $averageTime = $totalAttempts > 0 ? $totalTime / $totalAttempts : 0;
        $accuracyRate = $totalQuestions > 0 ? ($totalCorrect / $totalQuestions) * 100 : 0;

        return response()->json([
            'user_id' => $userId,
            'leaderboard_type' => $type,
            'rank' => $leaderboardEntry->rank ?? null,
            'total_score' => $totalScore,
            'statistics' => [
                'participation_count' => $totalAttempts,
                'total_correct_answers' => $totalCorrect,
                'total_wrong_answers' => $totalWrong,
                'total_skipped_answers' => $totalSkipped,
                'total_questions_answered' => $totalQuestions,
                'average_score' => round($averageScore, 2),
                'average_correct_answers' => round($averageCorrect, 2),
                'average_time_taken' => round($averageTime, 2),
                'accuracy_rate' => round($accuracyRate, 2),
                'best_score' => $attempts->max('score') ?? 0,
                'worst_score' => $attempts->min('score') ?? 0,
            ],
            'period' => [
                'start' => $type !== 'lifetime' ? $this->getStartDateForType($type, now())->toDateString() : null,
                'end' => $type !== 'lifetime' ? $this->getEndDateForType($type, now())->toDateString() : null,
            ],
        ]);
    }

    /**
     * Get all leaderboard types with aggregated statistics.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function getAllLeaderboardsSummary(Request $request): \Illuminate\Http\JsonResponse
    {
        $types = ['daily', 'weekly', 'monthly', 'yearly', 'lifetime'];
        $summaries = [];

        foreach ($types as $type) {
            $startDate = $this->getStartDateForType($type, now());
            $endDate = $this->getEndDateForType($type, now());

            $query = ExamAttempt::where('status', 'completed')
                ->whereHas('student', function ($query) {
                    $query->where('is_premium', true);
                });
            if ($type !== 'lifetime') {
                $query->whereBetween('created_at', [$startDate, $endDate]);
            }

            $stats = (clone $query)->selectRaw('
                COUNT(*) as total_quizzes,
                COUNT(DISTINCT student_id) as total_participants,
                COALESCE(SUM(correct_answers), 0) as total_correct,
                COALESCE(SUM(wrong_answers), 0) as total_wrong,
                COALESCE(SUM(total_questions), 0) as total_questions
            ')->first();

            $totalQuestions = $stats->total_questions;
            $totalCorrect = $stats->total_correct;
            $accuracyRate = $totalQuestions > 0 ? ($totalCorrect / $totalQuestions) * 100 : 0;

            $summaries[$type] = [
                'period_start' => $type !== 'lifetime' ? $startDate->toDateString() : null,
                'period_end' => $type !== 'lifetime' ? $endDate->toDateString() : null,
                'total_quizzes_participated' => $stats->total_quizzes,
                'total_participants' => $stats->total_participants,
                'total_correct_answers' => $totalCorrect,
                'total_wrong_answers' => $stats->total_wrong,
                'total_questions_answered' => $totalQuestions,
                'accuracy_rate' => round($accuracyRate, 2),
            ];
        }

        return response()->json([
            'summaries' => $summaries,
        ]);
    }

    /**
     * Get start date based on leaderboard type.
     *
     * @param  string  $type
     * @param  \Carbon\Carbon|string  $date
     * @return \Carbon\Carbon
     */
    private function getStartDateForType(string $type, $date = null): \Carbon\Carbon
    {
        $date = \Carbon\Carbon::parse($date ?? now());
        
        switch ($type) {
            case 'daily':
                return $date->copy()->startOfDay();
            case 'weekly':
                return $date->copy()->startOfWeek();
            case 'monthly':
                return $date->copy()->startOfMonth();
            case 'yearly':
                return $date->copy()->startOfYear();
            case 'lifetime':
                return \Carbon\Carbon::createFromTimestamp(0);
            default:
                return $date->copy()->startOfDay();
        }
    }

    /**
     * Get leaderboard for quiz category.
     *
     * @param  int  $categoryId
     * @param  string  $type
     * @return \Illuminate\Http\JsonResponse
     */
    public function getQuizCategoryLeaderboard(int $categoryId, string $type = 'lifetime'): \Illuminate\Http\JsonResponse
    {
        $entries = Leaderboard::where('category_id', $categoryId)
            ->where('leaderboard_type', $type)
            ->where('mode', 'quiz')
            ->with(['student:id,name,email,avatar'])
            ->orderBy('rank')
            ->limit(100)
            ->get();

        return response()->json([
            'category_id' => $categoryId,
            'leaderboard_type' => $type,
            'entries' => $entries->map(fn($e) => [
                'rank' => $e->rank,
                'student_id' => $e->student_id,
                'student_name' => $e->student?->name,
                'student_email' => $e->student?->email,
                'total_points' => $e->total_points,
                'score' => $e->score,
                'correct_answers' => $e->correct_answers,
                'participation_count' => $e->participation_count,
            ]),
        ]);
    }

    /**
     * Get leaderboard for quiz category by slug.
     *
     * @param  string  $slug
     * @param  string  $type
     * @return \Illuminate\Http\JsonResponse
     */
    public function getQuizLeaderboardBySlug(string $slug, string $type = 'lifetime'): \Illuminate\Http\JsonResponse
    {
        $category = \App\Models\ExamCategory::where('slug', $slug)->firstOrFail();
        
        return $this->getQuizCategoryLeaderboard($category->id, $type);
    }

    /**
     * Get user rank in quiz category.
     *
     * @param  int  $categoryId
     * @param  int  $userId
     * @param  string  $type
     * @return \Illuminate\Http\JsonResponse
     */
    public function getUserQuizRank(int $categoryId, int $userId, string $type = 'lifetime'): \Illuminate\Http\JsonResponse
    {
        $entry = Leaderboard::where('category_id', $categoryId)
            ->where('student_id', $userId)
            ->where('leaderboard_type', $type)
            ->first();

        if (!$entry) {
            return response()->json([
                'rank' => null,
                'message' => 'No entry found for this user',
            ]);
        }

        return response()->json([
            'rank' => $entry->rank,
            'total_points' => $entry->total_points,
            'score' => $entry->score,
            'correct_answers' => $entry->correct_answers,
            'participation_count' => $entry->participation_count,
        ]);
    }

    /**
     * Get end date based on leaderboard type.
     *
     * @param  string  $type
     * @param  \Carbon\Carbon|string  $date
     * @return \Carbon\Carbon
     */
    private function getEndDateForType(string $type, $date = null): \Carbon\Carbon
    {
        $date = \Carbon\Carbon::parse($date ?? now());
        
        switch ($type) {
            case 'daily':
                return $date->copy()->endOfDay();
            case 'weekly':
                return $date->copy()->endOfWeek();
            case 'monthly':
                return $date->copy()->endOfMonth();
            case 'yearly':
                return $date->copy()->endOfYear();
            case 'lifetime':
                return now();
            default:
                return $date->copy()->endOfDay();
        }
    }
}
