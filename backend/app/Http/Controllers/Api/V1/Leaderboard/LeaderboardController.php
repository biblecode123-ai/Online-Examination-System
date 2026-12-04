<?php

namespace App\Http\Controllers\Api\V1\Leaderboard;

use App\Http\Controllers\Api\V1\BaseController;
use App\Http\Resources\LeaderboardResource;
use App\Models\Exam;
use App\Models\ExamAttempt;
use App\Models\Leaderboard;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class LeaderboardController extends BaseController
{
    public function index(): JsonResponse
    {
        $leaderboard = Leaderboard::whereHas('student', function ($query) {
                $query->where('is_premium', true);
            })
            ->with(['student'])
            ->orderBy('rank', 'asc')
            ->paginate(10);

        return $this->resourceCollectionResponse(LeaderboardResource::collection($leaderboard));
    }

    public function store(Request $request): JsonResponse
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
            return $this->validationErrorResponse($validator->errors());
        }

        $leaderboard = Leaderboard::create($request->all());

        return $this->createdResponse(new LeaderboardResource($leaderboard), 'Leaderboard entry created successfully');
    }

    public function show($id): JsonResponse
    {
        $leaderboard = Leaderboard::with(['student', 'exam'])->findOrFail($id);

        return $this->resourceResponse(new LeaderboardResource($leaderboard));
    }

    public function update(Request $request, $id): JsonResponse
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
            return $this->validationErrorResponse($validator->errors());
        }

        $leaderboard = Leaderboard::findOrFail($id);
        $leaderboard->update($request->all());

        return $this->resourceResponse(new LeaderboardResource($leaderboard), 'Leaderboard entry updated successfully');
    }

    public function destroy($id): JsonResponse
    {
        $leaderboard = Leaderboard::findOrFail($id);
        $leaderboard->delete();

        return $this->noContentResponse('Leaderboard entry deleted successfully');
    }

    public function getDailyLeaderboard(Request $request): JsonResponse
    {
        // Scope to the current window: a "daily" board must show today's
        // rows only, not every daily row ever recorded.
        $dailyLeaderboard = Leaderboard::where('leaderboard_type', 'daily')
            ->inPeriod(now()->startOfDay(), now()->endOfDay())
            ->whereHas('student', function ($query) {
                $query->where('is_premium', true);
            })
            ->with(['student'])
            ->orderBy('score', 'desc')
            ->orderBy('time_taken', 'asc')
            ->paginate(10);

        $dailyLeaderboard->getCollection()->transform(function ($entry, $index) use ($dailyLeaderboard) {
            $entry->rank = ($dailyLeaderboard->currentPage() - 1) * $dailyLeaderboard->perPage() + $index + 1;
            return $entry;
        });

        return $this->resourceCollectionResponse(LeaderboardResource::collection($dailyLeaderboard));
    }

    public function getWeeklyLeaderboard(Request $request): JsonResponse
    {
        $weeklyLeaderboard = Leaderboard::where('leaderboard_type', 'weekly')
            ->inPeriod(now()->startOfWeek(), now()->endOfWeek())
            ->whereHas('student', function ($query) {
                $query->where('is_premium', true);
            })
            ->with(['student'])
            ->orderBy('score', 'desc')
            ->orderBy('time_taken', 'asc')
            ->paginate(10);

        $weeklyLeaderboard->getCollection()->transform(function ($entry, $index) use ($weeklyLeaderboard) {
            $entry->rank = ($weeklyLeaderboard->currentPage() - 1) * $weeklyLeaderboard->perPage() + $index + 1;
            return $entry;
        });

        return $this->resourceCollectionResponse(LeaderboardResource::collection($weeklyLeaderboard));
    }

    public function getMonthlyLeaderboard(Request $request): JsonResponse
    {
        $monthlyLeaderboard = Leaderboard::where('leaderboard_type', 'monthly')
            ->inPeriod(now()->startOfMonth(), now()->endOfMonth())
            ->whereHas('student', function ($query) {
                $query->where('is_premium', true);
            })
            ->with(['student'])
            ->orderBy('score', 'desc')
            ->orderBy('time_taken', 'asc')
            ->paginate(10);

        $monthlyLeaderboard->getCollection()->transform(function ($entry, $index) use ($monthlyLeaderboard) {
            $entry->rank = ($monthlyLeaderboard->currentPage() - 1) * $monthlyLeaderboard->perPage() + $index + 1;
            return $entry;
        });

        return $this->resourceCollectionResponse(LeaderboardResource::collection($monthlyLeaderboard));
    }

    public function getYearlyLeaderboard(Request $request): JsonResponse
    {
        $yearlyLeaderboard = Leaderboard::where('leaderboard_type', 'yearly')
            ->inPeriod(now()->startOfYear(), now()->endOfYear())
            ->whereHas('student', function ($query) {
                $query->where('is_premium', true);
            })
            ->with(['student'])
            ->orderBy('score', 'desc')
            ->orderBy('time_taken', 'asc')
            ->paginate(10);

        $yearlyLeaderboard->getCollection()->transform(function ($entry, $index) use ($yearlyLeaderboard) {
            $entry->rank = ($yearlyLeaderboard->currentPage() - 1) * $yearlyLeaderboard->perPage() + $index + 1;
            return $entry;
        });

        return $this->resourceCollectionResponse(LeaderboardResource::collection($yearlyLeaderboard));
    }

    public function getAllTimeLeaderboard(Request $request): JsonResponse
    {
        $allTimeLeaderboard = Leaderboard::where('leaderboard_type', 'lifetime')
            ->whereHas('student', function ($query) {
                $query->where('is_premium', true);
            })
            ->with(['student'])
            ->orderBy('score', 'desc')
            ->orderBy('time_taken', 'asc')
            ->paginate(10);

        $allTimeLeaderboard->getCollection()->transform(function ($entry, $index) use ($allTimeLeaderboard) {
            $entry->rank = ($allTimeLeaderboard->currentPage() - 1) * $allTimeLeaderboard->perPage() + $index + 1;
            return $entry;
        });

        return $this->resourceCollectionResponse(LeaderboardResource::collection($allTimeLeaderboard));
    }

    public function getExamLeaderboard(Request $request, $examId): JsonResponse
    {
        $validator = Validator::make(['exam_id' => $examId], [
            'exam_id' => 'required|exists:exams,id',
        ]);

        if ($validator->fails()) {
            return $this->validationErrorResponse($validator->errors());
        }

        $examLeaderboard = Leaderboard::where('leaderboard_type', 'exam_specific')
            ->where('exam_id', $examId)
            ->whereHas('student', function ($query) {
                $query->where('is_premium', true);
            })
            ->with(['student', 'exam'])
            ->orderBy('score', 'desc')
            ->orderBy('time_taken', 'asc')
            ->paginate(10);

        $examLeaderboard->getCollection()->transform(function ($entry, $index) use ($examLeaderboard) {
            $entry->rank = ($examLeaderboard->currentPage() - 1) * $examLeaderboard->perPage() + $index + 1;
            return $entry;
        });

        return $this->resourceCollectionResponse(LeaderboardResource::collection($examLeaderboard));
    }

    public function getUserPositions($userId): JsonResponse
    {
        $validator = Validator::make(['user_id' => $userId], [
            'user_id' => 'required|exists:users,id',
        ]);

        if ($validator->fails()) {
            return $this->validationErrorResponse($validator->errors());
        }

        $userPositions = [];

        // 'lifetime' is the canonical all-time type; 'all_time' was a typo
        // that matched no rows, silently producing an empty position.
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

        return $this->successResponse($userPositions);
    }

    public function generateFromExamAttempts(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'exam_id' => 'required|exists:exams,id',
            'leaderboard_type' => 'required|in:daily,weekly,monthly,all_time,exam_specific',
            'mode' => 'nullable|string|in:study,test,gaming,practice',
        ]);

        if ($validator->fails()) {
            return $this->validationErrorResponse($validator->errors());
        }

        Leaderboard::where('leaderboard_type', $request->leaderboard_type)
            ->when($request->leaderboard_type === 'exam_specific', function ($query) use ($request) {
            return $query->where('exam_id', $request->exam_id);
        })
            ->delete();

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

        return $this->createdResponse([
            'entries' => $leaderboardEntries,
            'total_entries' => count($leaderboardEntries),
        ], 'Leaderboard generated successfully');
    }

    public function getStatistics(): JsonResponse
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

        return $this->successResponse([
            'total_entries' => $totalEntries,
            'entries_by_type' => $entriesByType,
            'top_performers' => LeaderboardResource::collection($topPerformers),
            'average_score' => round($averageScore ?? 0, 2),
            'average_time' => round($averageTime ?? 0, 2),
        ]);
    }

    public function getByDateRange(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'start_date' => 'required|date',
            'end_date' => 'required|date|after_or_equal:start_date',
            'leaderboard_type' => 'nullable|in:daily,weekly,monthly,all_time,exam_specific',
        ]);

        if ($validator->fails()) {
            return $this->validationErrorResponse($validator->errors());
        }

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
            ->get()
            ->map(function ($entry, $index) {
            $entry->rank = $index + 1;
            return $entry;
        });

        return $this->resourceCollectionResponse(LeaderboardResource::collection($leaderboard));
    }

    public function getTopPerformers(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'limit' => 'nullable|integer|min:1|max:100',
            'leaderboard_type' => 'nullable|in:daily,weekly,monthly,all_time,exam_specific',
        ]);

        if ($validator->fails()) {
            return $this->validationErrorResponse($validator->errors());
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

        return $this->resourceCollectionResponse(LeaderboardResource::collection($topPerformers));
    }

    public function getRankedLeaderboard(Request $request): JsonResponse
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
            return $this->validationErrorResponse($validator->errors());
        }

        $type = $request->input('leaderboard_type');
        $examId = $request->input('exam_id');
        $page = $request->input('page', 1);
        $perPage = $request->input('per_page', 10);
        $includeUserRank = $request->boolean('include_user_rank', false);
        $userId = $request->input('user_id');

        $query = Leaderboard::with(['student', 'exam'])
            ->whereHas('student', function ($query) {
                $query->where('is_premium', true);
            })
            ->where('leaderboard_type', $type);

        if ($type === 'exam_specific' && $examId) {
            $query->where('exam_id', $examId);
        }

        $totalCount = $query->count();

        $entries = $query->orderBy('score', 'desc')
            ->orderBy('time_taken', 'asc')
            ->skip(($page - 1) * $perPage)
            ->take($perPage)
            ->get();

        $entries = $this->calculateRanksWithTies($entries);

        $userRank = null;
        if ($includeUserRank && $userId) {
            $userRank = $this->getUserRankInLeaderboard($type, $userId, $examId);
        }

        return $this->successResponse([
            'data' => LeaderboardResource::collection($entries),
            'user_rank' => $userRank,
        ], 'Success', 200, [
            'current_page' => $page,
            'per_page' => $perPage,
            'total' => $totalCount,
            'total_pages' => ceil($totalCount / $perPage),
            'leaderboard_type' => $type,
            'exam_id' => $examId,
        ]);
    }

    private function calculateRanksWithTies($entries)
    {
        $rank = 1;
        $prevScore = null;
        $prevTime = null;
        $position = 0;

        return $entries->map(function ($entry) use (&$rank, &$prevScore, &$prevTime, &$position) {
            $position++;

            if ($prevScore !== null &&
            $entry->score == $prevScore &&
            $entry->time_taken == $prevTime) {
                $entry->calculated_rank = $rank;
            }
            else {
                $rank = $position;
                $entry->calculated_rank = $rank;
            }

            $prevScore = $entry->score;
            $prevTime = $entry->time_taken;

            return $entry;
        });
    }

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

    public function getLeaderboardStats(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'leaderboard_type' => 'nullable|in:daily,weekly,monthly,all_time,exam_specific',
        ]);

        if ($validator->fails()) {
            return $this->validationErrorResponse($validator->errors());
        }

        $type = $request->input('leaderboard_type');

        $query = Leaderboard::whereHas('student', function ($query) {
                $query->where('is_premium', true);
            });

        if ($type) {
            $query->where('leaderboard_type', $type);
        }

        $stats = [
            'total_entries' => $query->count(),
            'average_score' => round($query->avg('score') ?? 0, 2),
            'average_time' => round($query->avg('time_taken') ?? 0, 0),
            'highest_score' => $query->max('score') ?? 0,
            'lowest_score' => $query->min('score') ?? 0,
            'average_accuracy' => round($query->avg('accuracy_rate') ?? 0, 2),
        ];

        $byType = Leaderboard::select('leaderboard_type')
            ->selectRaw('COUNT(*) as count')
            ->selectRaw('AVG(score) as avg_score')
            ->selectRaw('MAX(score) as max_score')
            ->selectRaw('MIN(score) as min_score')
            ->groupBy('leaderboard_type')
            ->get();

        $topPerformers = Leaderboard::with(['student:id,name,email'])
            ->when($type, function ($q) use ($type) {
            return $q->where('leaderboard_type', $type);
        })
            ->orderBy('score', 'desc')
            ->orderBy('time_taken', 'asc')
            ->limit(10)
            ->get();

        $topPerformers = $this->calculateRanksWithTies($topPerformers);

        $uniqueUsers = Leaderboard::distinct('student_id')->count('student_id');

        return $this->successResponse([
            'statistics' => $stats,
            'by_type' => $byType,
            'top_performers' => LeaderboardResource::collection($topPerformers),
            'unique_participants' => $uniqueUsers,
        ]);
    }

    public function getExamLeaderboardWithDetails(int $examId, Request $request): JsonResponse
    {
        $validator = Validator::make(['exam_id' => $examId], [
            'exam_id' => 'required|exists:exams,id',
        ]);

        if ($validator->fails()) {
            return $this->validationErrorResponse($validator->errors());
        }

        $page = $request->input('page', 1);
        $perPage = $request->input('per_page', 10);

        $exam = Exam::findOrFail($examId);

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

        return $this->successResponse([
            'exam' => [
                'id' => $exam->id,
                'exam_title' => $exam->title ?? $exam->exam_title,
                'category_id' => $exam->category_id,
            ],
            'data' => LeaderboardResource::collection($entries),
        ], 'Success', 200, [
            'current_page' => $page,
            'per_page' => $perPage,
            'total' => $totalCount,
            'total_pages' => ceil($totalCount / $perPage),
        ]);
    }

    public function generateLeaderboard(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'leaderboard_type' => 'required|in:daily,weekly,monthly,yearly,lifetime',
            'period_date' => 'nullable|date',
        ]);

        if ($validator->fails()) {
            return $this->validationErrorResponse($validator->errors());
        }

        $type = $request->input('leaderboard_type');
        $periodDate = $request->input('period_date', now());

        $startDate = $this->getStartDateForType($type, $periodDate);
        $endDate = $this->getEndDateForType($type, $periodDate);

        $attempts = ExamAttempt::whereBetween('created_at', [$startDate, $endDate])
            ->where('status', 'completed')
            ->whereHas('student', function ($query) {
                $query->where('is_premium', true);
            })
            ->get();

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

        $leaderboardEntries = [];
        foreach ($studentStats as $studentId => $stats) {
            $totalQuestions = $stats['total_questions'];
            $correctAnswers = $stats['total_correct'];
            $participationCount = $stats['participation_count'];

            $averageScore = $participationCount > 0 ? $stats['total_score'] / $participationCount : 0;
            $averageTime = $participationCount > 0 ? $stats['total_time_taken'] / $participationCount : 0;
            $accuracyRate = $totalQuestions > 0 ? ($correctAnswers / $totalQuestions) * 100 : 0;

            $entry = Leaderboard::updateOrCreate(
                [
                    'student_id' => $studentId,
                    'leaderboard_type' => $type,
                ],
                [
                    'score' => $stats['total_score'],
                    'rank' => 0,
                    'time_taken' => $averageTime,
                    'accuracy_rate' => $accuracyRate,
                    'correct_answers' => $correctAnswers,
                    'wrong_answers' => $stats['total_wrong'],
                    'skipped_answers' => $stats['total_skipped'],
                    'total_questions' => $totalQuestions,
                    'participation_count' => $participationCount,
                    'average_score' => $averageScore,
                    'period_start' => $startDate,
                    'period_end' => $endDate,
                ]
            );

            $leaderboardEntries[] = $entry;
        }

        $sortedEntries = collect($leaderboardEntries)->sortByDesc('score');
        $rank = 1;
        foreach ($sortedEntries as $entry) {
            Leaderboard::where('id', $entry->id)->update(['rank' => $rank]);
            $rank++;
        }

        return $this->successResponse([
            'leaderboard_type' => $type,
            'period_start' => $startDate->toDateString(),
            'period_end' => $endDate->toDateString(),
            'total_participants' => count($studentStats),
        ], 'Leaderboard generated successfully');
    }

    public function getUserStatistics(int $userId, Request $request): JsonResponse
    {
        $validator = Validator::make(
            ['user_id' => $userId] + $request->all(),
            [
                'user_id' => 'required|exists:users,id',
                'leaderboard_type' => 'nullable|in:daily,weekly,monthly,yearly,lifetime',
            ]
        );

        if ($validator->fails()) {
            return $this->validationErrorResponse($validator->errors());
        }

        $type = $request->input('leaderboard_type', 'lifetime');

        $leaderboardEntry = Leaderboard::where('student_id', $userId)
            ->where('leaderboard_type', $type)
            ->first();

        $query = ExamAttempt::where('user_id', $userId)
            ->where('status', 'completed');

        if ($type !== 'lifetime') {
            $startDate = $this->getStartDateForType($type, now());
            $endDate = $this->getEndDateForType($type, now());
            $query->whereBetween('created_at', [$startDate, $endDate]);
        }

        $attempts = $query->get();

        $totalAttempts = $attempts->count();
        $totalScore = $attempts->sum('score');
        $totalCorrect = $attempts->sum('correct_answers');
        $totalWrong = $attempts->sum('wrong_answers');
        $totalSkipped = $attempts->sum('skipped_answers');
        $totalQuestions = $attempts->sum('total_questions');
        $totalTime = $attempts->sum('time_taken');

        $averageScore = $totalAttempts > 0 ? $totalScore / $totalAttempts : 0;
        $averageTime = $totalAttempts > 0 ? $totalTime / $totalAttempts : 0;
        $accuracyRate = $totalQuestions > 0 ? ($totalCorrect / $totalQuestions) * 100 : 0;

        return $this->successResponse([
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
                'average_correct_answers' => round($totalAttempts > 0 ? $totalCorrect / $totalAttempts : 0, 2),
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

    public function getAllLeaderboardsSummary(Request $request): JsonResponse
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

            $attempts = $query->get();
            $totalParticipants = $attempts->pluck('student_id')->unique()->count();
            $totalCorrect = $attempts->sum('correct_answers');
            $totalQuestions = $attempts->sum('total_questions');
            $accuracyRate = $totalQuestions > 0 ? ($totalCorrect / $totalQuestions) * 100 : 0;

            $summaries[$type] = [
                'period_start' => $type !== 'lifetime' ? $startDate->toDateString() : null,
                'period_end' => $type !== 'lifetime' ? $endDate->toDateString() : null,
                'total_quizzes_participated' => $attempts->count(),
                'total_participants' => $totalParticipants,
                'total_correct_answers' => $totalCorrect,
                'total_wrong_answers' => $attempts->sum('wrong_answers'),
                'total_questions_answered' => $totalQuestions,
                'accuracy_rate' => round($accuracyRate, 2),
            ];
        }

        return $this->successResponse(['summaries' => $summaries]);
    }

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

    public function getQuizCategoryLeaderboard(int $categoryId, string $type = 'lifetime'): JsonResponse
    {
        $entries = Leaderboard::where('category_id', $categoryId)
            ->where('leaderboard_type', $type)
            ->where('mode', 'quiz')
            ->with(['student:id,name,email,avatar'])
            ->orderBy('rank')
            ->limit(100)
            ->get();

        return $this->successResponse([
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

    public function getQuizLeaderboardBySlug(string $slug, string $type = 'lifetime'): JsonResponse
    {
        $category = \App\Models\ExamCategory::where('slug', $slug)->firstOrFail();

        return $this->getQuizCategoryLeaderboard($category->id, $type);
    }

    public function getUserQuizRank(int $categoryId, int $userId, string $type = 'lifetime'): JsonResponse
    {
        $entry = Leaderboard::where('category_id', $categoryId)
            ->where('student_id', $userId)
            ->where('leaderboard_type', $type)
            ->first();

        if (!$entry) {
            return $this->notFoundResponse('No entry found for this user');
        }

        return $this->successResponse([
            'rank' => $entry->rank,
            'total_points' => $entry->total_points,
            'score' => $entry->score,
            'correct_answers' => $entry->correct_answers,
            'participation_count' => $entry->participation_count,
        ]);
    }
}
