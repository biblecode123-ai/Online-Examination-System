<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\StudyPlan;
use App\Models\StudyPlanTask;
use App\Models\StudySession;
use App\Models\StudyQuiz;
use App\Models\StudyPlanNotification;
use App\Models\Department;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class StudyAdminController extends Controller
{
    public function plans(Request $request)
    {
        try {
            $query = StudyPlan::with([
                'student.department:id,name',
                'student.university:id,name_en,name_am',
                'department:id,name',
                'targets.course:id,name',
                'targets.chapter:id,name',
                'targets.topic:id,topic_name',
                'availabilities',
                'tasks' => function ($q) {
                    $q->orderBy('scheduled_date', 'desc');
                },
            ]);

            // Debug: log the query parameters
            Log::info('StudyAdmin::plans request params:', $request->all());

            if ($request->filled('department_id')) {
                $query->where('department_id', $request->department_id);
            }
            if ($request->filled('purpose')) {
                $query->where('purpose', $request->purpose);
            }
            if ($request->filled('status')) {
                $query->where('status', $request->status);
            }
            if ($request->filled('student_id')) {
                $query->where('student_id', $request->student_id);
            }
            if ($request->filled('search')) {
                $query->whereHas('student', function ($q) use ($request) {
                    $q->where('name', 'like', '%' . $request->search . '%');
                });
            } elseif ($request->filled('q')) {
                $query->whereHas('student', function ($q) use ($request) {
                    $q->where('name', 'like', '%' . $request->q . '%');
                });
            }
            if ($request->filled('date_from')) {
                $query->whereDate('created_at', '>=', $request->date_from);
            }
            if ($request->filled('date_to')) {
                $query->whereDate('created_at', '<=', $request->date_to);
            }
            if ($request->filled('days')) {
                $query->whereDate('created_at', '>=', now()->subDays((int) $request->days));
            }

            $perPage = min(max((int) ($request->get('per_page') ?? $request->get('limit', 15)), 1), 100);
            $plans = $query->orderBy('created_at', 'desc')->paginate($perPage);

            $plans->getCollection()->transform(function ($plan) {
                return (new \App\Http\Resources\StudyPlanResource($plan))->toArray(request());
            });

            return response()->json($plans);
        } catch (\Exception $e) {
            Log::error('StudyAdmin::plans error: ' . $e->getMessage());
            return response()->json(['message' => 'Failed to fetch study plans'], 500);
        }
    }

    public function planDetail($id)
    {
        try {
            $plan = StudyPlan::with([
                'student.department:id,name',
                'student.university:id,name_en,name_am',
                'department:id,name',
                'targets.course:id,name',
                'targets.chapter:id,name',
                'targets.topic:id,topic_name',
                'targets.subTopic:id,name',
                'availabilities',
                'tasks.target.course:id,name',
                'tasks.target.chapter:id,name',
                'tasks.target.topic:id,topic_name',
            ])->findOrFail($id);

            return response()->json(new \App\Http\Resources\StudyPlanResource($plan));
        } catch (\Illuminate\Database\Eloquent\ModelNotFoundException $e) {
            return response()->json(['message' => 'Study plan not found'], 404);
        } catch (\Exception $e) {
            // A server error must not masquerade as 404 — the CMS treats 404
            // as "plan deleted" and silently bounces the admin to the list.
            Log::error('StudyAdmin::planDetail error: ' . $e->getMessage());
            return response()->json(['message' => 'Failed to load study plan', 'error' => $e->getMessage()], 500);
        }
    }

    public function tasks(Request $request)
    {
        try {
            $query = StudyPlanTask::with([
                'studyPlan:id,student_id,purpose,status',
                'studyPlan.student:id,name,email',
                'studyPlan.department:id,name',
                'target.course:id,name',
                'target.chapter:id,name',
                'target.topic:id,topic_name',
            ]);

            if ($request->filled('department_id')) {
                $query->whereHas('studyPlan', function ($q) use ($request) {
                    $q->where('department_id', $request->department_id);
                });
            }
            if ($request->filled('status')) {
                $query->where('status', $request->status);
            }
            if ($request->filled('student_id')) {
                $query->whereHas('studyPlan', function ($q) use ($request) {
                    $q->where('student_id', $request->student_id);
                });
            }
            if ($request->filled('date_from')) {
                $query->whereDate('scheduled_date', '>=', $request->date_from);
            }
            if ($request->filled('date_to')) {
                $query->whereDate('scheduled_date', '<=', $request->date_to);
            }
            if ($request->filled('search')) {
                $query->whereHas('studyPlan.student', function ($q) use ($request) {
                    $q->where('name', 'like', '%' . $request->search . '%');
                });
            }

            $perPage = min(max((int) $request->get('per_page', 15), 1), 100);
            $tasks = $query->orderBy('scheduled_date', 'desc')->paginate($perPage);

            return response()->json($tasks);
        } catch (\Exception $e) {
            Log::error('StudyAdmin::tasks error: ' . $e->getMessage());
            return response()->json(['message' => 'Failed to fetch study tasks'], 500);
        }
    }

    public function taskDetail($id)
    {
        try {
            $task = StudyPlanTask::with([
                'studyPlan:id,student_id,purpose,status,department_id',
                'studyPlan.student:id,name,email',
                'studyPlan.department:id,name',
                'target.course:id,name',
                'target.chapter:id,name',
                'target.topic:id,topic_name',
            ])->findOrFail($id);

            $task->load('studyPlan.availabilities');

            return response()->json($task);
        } catch (\Exception $e) {
            Log::error('StudyAdmin::taskDetail error: ' . $e->getMessage());
            return response()->json(['message' => 'Task not found'], 404);
        }
    }

    public function sessions(Request $request)
    {
        try {
            $query = StudySession::with([
                'task:id,study_plan_id,title,scheduled_date,status',
                'task.studyPlan:id,student_id,department_id',
                'task.studyPlan.student:id,name,email',
                'task.studyPlan.department:id,name',
            ]);

            if ($request->filled('department_id')) {
                $query->whereHas('task.studyPlan', function ($q) use ($request) {
                    $q->where('department_id', $request->department_id);
                });
            }
            if ($request->filled('student_id')) {
                $query->whereHas('task.studyPlan', function ($q) use ($request) {
                    $q->where('student_id', $request->student_id);
                });
            }
            if ($request->filled('status')) {
                if ($request->status === 'active') {
                    $query->whereNull('ended_at');
                } elseif ($request->status === 'completed') {
                    $query->whereNotNull('ended_at');
                }
            }
            if ($request->filled('date_from')) {
                $query->whereDate('started_at', '>=', $request->date_from);
            }
            if ($request->filled('date_to')) {
                $query->whereDate('started_at', '<=', $request->date_to);
            }

            $perPage = min(max((int) $request->get('per_page', 15), 1), 100);
            $sessions = $query->orderBy('started_at', 'desc')->paginate($perPage);

            return response()->json($sessions);
        } catch (\Exception $e) {
            Log::error('StudyAdmin::sessions error: ' . $e->getMessage());
            return response()->json(['message' => 'Failed to fetch study sessions'], 500);
        }
    }

    public function quizzes(Request $request)
    {
        try {
            $query = StudyQuiz::with([
                'student:id,name,email',
                'task:id,study_plan_id,title,scheduled_date',
                'task.studyPlan:id,department_id',
                'task.studyPlan.department:id,name',
            ]);

            if ($request->filled('department_id')) {
                $query->whereHas('task.studyPlan', function ($q) use ($request) {
                    $q->where('department_id', $request->department_id);
                });
            }
            if ($request->filled('student_id')) {
                $query->where('student_id', $request->student_id);
            }
            if ($request->filled('date_from')) {
                $query->whereDate('created_at', '>=', $request->date_from);
            }
            if ($request->filled('date_to')) {
                $query->whereDate('created_at', '<=', $request->date_to);
            }

            $perPage = min(max((int) $request->get('per_page', 15), 1), 100);
            $quizzes = $query->orderBy('created_at', 'desc')->paginate($perPage);

            return response()->json($quizzes);
        } catch (\Exception $e) {
            Log::error('StudyAdmin::quizzes error: ' . $e->getMessage());
            return response()->json(['message' => 'Failed to fetch study quizzes'], 500);
        }
    }

    public function quizDetail($id)
    {
        try {
            $quiz = StudyQuiz::with([
                'student:id,name,email',
                'task:id,study_plan_id,title,scheduled_date',
                'answers.question:id,question_text,question_type,explanation',
                'answers.selectedOption:id,option_text,is_correct',
                'answers.question.options:id,question_id,option_text,is_correct',
            ])->findOrFail($id);

            return response()->json($quiz);
        } catch (\Exception $e) {
            Log::error('StudyAdmin::quizDetail error: ' . $e->getMessage());
            return response()->json(['message' => 'Quiz not found'], 404);
        }
    }

    public function notifications(Request $request)
    {
        try {
            $query = StudyPlanNotification::with([
                'user:id,name,email',
                'studyPlan:id,purpose',
                'studyPlanTask:id,title,scheduled_date',
            ]);

            if ($request->filled('type')) {
                $query->where('type', $request->type);
            }
            if ($request->filled('is_read')) {
                $query->where('is_read', $request->boolean('is_read'));
            }
            if ($request->filled('user_id')) {
                $query->where('user_id', $request->user_id);
            }
            if ($request->filled('date_from')) {
                $query->whereDate('created_at', '>=', $request->date_from);
            }
            if ($request->filled('date_to')) {
                $query->whereDate('created_at', '<=', $request->date_to);
            }

            $perPage = min(max((int) $request->get('per_page', 15), 1), 100);
            $notifications = $query->orderBy('created_at', 'desc')->paginate($perPage);

            return response()->json($notifications);
        } catch (\Exception $e) {
            Log::error('StudyAdmin::notifications error: ' . $e->getMessage());
            return response()->json(['message' => 'Failed to fetch notifications'], 500);
        }
    }

    public function analytics(Request $request)
    {
        try {
            $planQuery = StudyPlan::query();
            $taskQuery = StudyPlanTask::query();
            $quizQuery = StudyQuiz::query();

            if ($request->filled('department_id')) {
                $planQuery->where('department_id', $request->department_id);
                $taskQuery->whereHas('studyPlan', fn($q) => $q->where('department_id', $request->department_id));
                $quizQuery->whereHas('task.studyPlan', fn($q) => $q->where('department_id', $request->department_id));
            }
            if ($request->filled('date_from')) {
                $planQuery->whereDate('created_at', '>=', $request->date_from);
            }
            if ($request->filled('date_to')) {
                $planQuery->whereDate('created_at', '<=', $request->date_to);
            }

            $totalPlans = (clone $planQuery)->count();
            $activePlans = (clone $planQuery)->where('status', 'active')->count();
            $completedPlans = (clone $planQuery)->where('status', 'completed')->count();
            $totalQuizzes = (clone $quizQuery)->count();
            $avgScore = (clone $quizQuery)->where('status', 'completed')->avg('score');
            $completedTasks = (clone $taskQuery)->where('status', 'completed')->count();
            $totalTasks = (clone $taskQuery)->count();
            $completionRate = $totalTasks > 0 ? round(($completedTasks / $totalTasks) * 100, 1) : 0;

            $recentDays = 7;
            $tasksByDay = StudyPlanTask::select(
                DB::raw('DATE(scheduled_date) as date'),
                DB::raw('COUNT(*) as total'),
                DB::raw('SUM(CASE WHEN status = "completed" THEN 1 ELSE 0 END) as completed'),
                DB::raw('SUM(CASE WHEN status = "missed" THEN 1 ELSE 0 END) as missed')
            )
                ->whereDate('scheduled_date', '>=', now()->subDays($recentDays))
                ->groupBy('date')
                ->orderBy('date')
                ->get();

            return response()->json([
                'kpi' => [
                    'total_plans' => $totalPlans,
                    'active_plans' => $activePlans,
                    'completed_plans' => $completedPlans,
                    'total_quizzes' => $totalQuizzes,
                    'average_score' => round($avgScore ?? 0, 1),
                    'completion_rate' => $completionRate,
                ],
                'tasks_by_day' => $tasksByDay,
            ]);
        } catch (\Exception $e) {
            Log::error('StudyAdmin::analytics error: ' . $e->getMessage());
            return response()->json(['message' => 'Failed to fetch analytics'], 500);
        }
    }

    public function studentInsights($id)
    {
        try {
            $student = User::with('department:id,name')->findOrFail($id);

            $planIds = StudyPlan::where('student_id', $id)->pluck('id');

            $totalPlans = $planIds->count();
            $activePlans = StudyPlan::where('student_id', $id)->where('status', 'active')->count();
            $completedTasks = StudyPlanTask::whereIn('study_plan_id', $planIds)->where('status', 'completed')->count();
            $missedTasks = StudyPlanTask::whereIn('study_plan_id', $planIds)->where('status', 'missed')->count();
            $totalTasks = StudyPlanTask::whereIn('study_plan_id', $planIds)->count();

            $avgQuizScore = StudyQuiz::where('student_id', $id)
                ->where('status', 'completed')
                ->avg('score');

            $topicPerformance = DB::table('student_topic_performance')
                ->join('topics', 'student_topic_performance.topic_id', '=', 'topics.id')
                ->where('student_topic_performance.student_id', $id)
                ->select('topics.id', 'topics.topic_name', 'student_topic_performance.mastery_score')
                ->orderBy('student_topic_performance.mastery_score', 'desc')
                ->get();

            $strongest = $topicPerformance->take(5);
            $weakest = $topicPerformance->sortBy('mastery_score')->take(5);

            return response()->json([
                'student' => $student,
                'insights' => [
                    'total_plans' => $totalPlans,
                    'active_plans' => $activePlans,
                    'completed_tasks' => $completedTasks,
                    'missed_tasks' => $missedTasks,
                    'total_tasks' => $totalTasks,
                    'average_quiz_score' => round($avgQuizScore ?? 0, 1),
                    'strongest_topics' => $strongest,
                    'weakest_topics' => $weakest,
                ],
            ]);
        } catch (\Exception $e) {
            Log::error('StudyAdmin::studentInsights error: ' . $e->getMessage());
            return response()->json(['message' => 'Failed to fetch student insights'], 500);
        }
    }

    public function atRiskStudents(Request $request)
    {
        try {
            $query = User::with(['department:id,name'])->whereHas('role', function ($q) { $q->where('slug', 'student'); });

            if ($request->filled('department_id')) {
                $query->where('department_id', $request->department_id);
            }
            if ($request->filled('search')) {
                $query->where('name', 'like', '%' . $request->search . '%');
            }
            if ($request->filled('date_from')) {
                $query->whereDate('created_at', '>=', $request->date_from);
            }
            if ($request->filled('date_to')) {
                $query->whereDate('created_at', '<=', $request->date_to);
            }
            if ($request->filled('days')) {
                $query->whereDate('created_at', '>=', now()->subDays((int) $request->days));
            }

            $perPage = min(max((int) ($request->get('per_page') ?? 15), 1), 100);
            $students = $query->orderBy('created_at', 'desc')->paginate($perPage);

            $enhancedData = $students->getCollection()->map(function ($student) {
                $student->plan_count = StudyPlan::where('student_id', $student->id)->count();
                $student->completed_tasks = StudyPlanTask::whereHas('studyPlan', function ($q) use ($student) {
                    $q->where('student_id', $student->id);
                })->where('status', 'completed')->count();
                $student->missed_tasks = StudyPlanTask::whereHas('studyPlan', function ($q) use ($student) {
                    $q->where('student_id', $student->id);
                })->where('status', 'missed')->count();
                $student->total_tasks = StudyPlanTask::whereHas('studyPlan', function ($q) use ($student) {
                    $q->where('student_id', $student->id);
                })->count();
                $student->avg_score = StudyQuiz::where('student_id', $student->id)->where('status', 'completed')->avg('score') ?? 0;
                $student->risk_score = $this->calculateRiskScore($student);
                
                return $student;
            });

            $students->setCollection($enhancedData);

            return response()->json($students);
        } catch (\Exception $e) {
            Log::error('StudyAdmin::atRiskStudents error: ' . $e->getMessage());
            return response()->json(['message' => 'Failed to fetch at-risk students'], 500);
        }
    }

    private function calculateRiskScore($student)
    {
        $score = 0;
        
        if ($student->plan_count === 0) $score += 30;
        else {
            $completionRate = $student->total_tasks > 0 ? ($student->completed_tasks / $student->total_tasks) * 100 : 0;
            $score += (100 - $completionRate) * 0.4;
        }
        
        if ($student->missed_tasks > 0) {
            $missedPenalty = min($student->missed_tasks * 5, 30);
            $score += $missedPenalty;
        }
        
        $score += (100 - min($student->avg_score, 100)) * 0.3;
        $score += ($student->created_at && now()->diffInDays($student->created_at) > 30) ? 10 : 0;
        
        return round(min($score, 100));
    }

    public function progress(Request $request)
    {
        try {
            $query = StudyPlan::with([
                'student:id,name,email',
                'department:id,name',
            ])->select(['id', 'student_id', 'department_id', 'purpose', 'status', 'created_at', 'updated_at']);

            if ($request->filled('department_id')) {
                $query->where('department_id', $request->department_id);
            }
            if ($request->filled('status')) {
                $query->where('status', $request->status);
            }
            if ($request->filled('student_id')) {
                $query->where('student_id', $request->student_id);
            }

            $perPage = min(max((int) $request->get('per_page', 15), 1), 100);
            $plans = $query->orderBy('created_at', 'desc')->paginate($perPage);

            $plans->getCollection()->transform(function ($plan) {
                $plan->task_count = StudyPlanTask::where('study_plan_id', $plan->id)->count();
                $plan->completed_tasks = StudyPlanTask::where('study_plan_id', $plan->id)->where('status', 'completed')->count();
                $plan->missed_tasks = StudyPlanTask::where('study_plan_id', $plan->id)->where('status', 'missed')->count();
                $plan->completion_rate = $plan->task_count > 0
                    ? round(($plan->completed_tasks / $plan->task_count) * 100, 1)
                    : 0;
                $plan->avg_quiz_score = StudyQuiz::whereHas('task', function ($q) use ($plan) {
                    $q->where('study_plan_id', $plan->id);
                })->where('status', 'completed')->avg('score') ?? 0;
                return $plan;
            });

            return response()->json($plans);
        } catch (\Exception $e) {
            Log::error('StudyAdmin::progress error: ' . $e->getMessage());
            return response()->json(['message' => 'Failed to fetch study progress'], 500);
        }
    }

    public function getBlueprintReadiness(Request $request)
    {
        try {
            $query = User::with(['department:id,name', 'studyPlans.department:id,name'])
                ->whereHas('role', function ($q) { $q->where('slug', 'student'); });

            if ($request->filled('department_id')) {
                $query->where('department_id', $request->department_id);
            }
            if ($request->filled('student_id')) {
                $query->where('id', $request->student_id);
            }

            $students = $query->get();

            $enhancedData = $students->map(function ($student) {
                $student->ready_score = $this->calculateReadinessScore($student);
                $student->recommendations = $this->generateRecommendations($student);
                $student->strong_areas = $this->getStrongAreas($student);
                $student->improvement_areas = $this->getImprovementAreas($student);
                
                return $student;
            });

            $departments = $enhancedData->pluck('department.name', 'department.id')->unique();
            $totalReady = $enhancedData->where('ready_score', '>=', 70)->count();
            $highRisk = $enhancedData->where('ready_score', '<', 40)->count();

            return response()->json([
                'students' => $enhancedData,
                'summary' => [
                    'total_students' => $students->count(),
                    'ready_score_distribution' => [
                        'excellent' => $enhancedData->where('ready_score', '>=', 85)->count(),
                        'good' => $enhancedData->whereBetween('ready_score', [70, 84])->count(),
                        'average' => $enhancedData->whereBetween('ready_score', [55, 69])->count(),
                        'below_average' => $enhancedData->whereBetween('ready_score', [40, 54])->count(),
                        'needs_support' => $enhancedData->where('ready_score', '<', 40)->count(),
                    ],
                    'department_readiness' => $this->getDepartmentReadiness($enhancedData),
                ],
                'summary' => [
                    'total_students' => $students->count(),
                    'overall_average_score' => round($enhancedData->avg('ready_score') ?? 0, 1),
                    'excellent_count' => $enhancedData->where('ready_score', '>=', 85)->count(),
                    'good_count' => $enhancedData->whereBetween('ready_score', [70, 84])->count(),
                    'average_count' => $enhancedData->whereBetween('ready_score', [55, 69])->count(),
                    'below_average_count' => $enhancedData->whereBetween('ready_score', [40, 54])->count(),
                    'needs_support_count' => $enhancedData->where('ready_score', '<', 40)->count(),
                    'ready_percentage' => $enhancedData->where('ready_score', '>=', 70)->count(),
                    'high_risk_percentage' => $enhancedData->where('ready_score', '<', 40)->count(),
                ],
                'departments' => $departments->toArray(),
            ]);
        } catch (\Exception $e) {
            Log::error('StudyAdmin::getBlueprintReadiness error: ' . $e->getMessage());
            return response()->json(['message' => 'Failed to fetch blueprint readiness'], 500);
        }
    }

    private function calculateReadinessScore($student)
    {
        $score = 0;
        
        if ($student->dept_id && $student->studyPlans->count() > 0) $score += 20;
        $completionRate = $student->total_tasks > 0 ? ($student->completed_tasks / $student->total_tasks) * 100 : 0;
        $score += min($completionRate, 40);
        
        $avgScore = $student->avg_score ?? 0;
        $score += min($avgScore, 30);
        
        if ($student->total_tasks > 0) $score += 10;
        
        $daysSinceLastActivity = $student->studyPlans->isNotEmpty() ? $student->studyPlans->max('updated_at') : now();
        if ($daysSinceLastActivity && now()->diffInDays($daysSinceLastActivity) < 7) $score += 10;
        
        $consistency = $student->studyPlans->count() > 0 ? 100 : 0;
        $score += $consistency;
        
        return round(min($score, 100));
    }

    private function generateRecommendations($student)
    {
        $recommendations = [];
        
        if ($student->plan_count === 0) {
            $recommendations[] = "Create a study plan to get started with structured learning";
        }
        
        if ($student->total_tasks > 0) {
            $completionRate = $student->total_tasks > 0 ? ($student->completed_tasks / $student->total_tasks) * 100 : 0;
            if ($completionRate < 30) {
                $recommendations[] = "Focus on completing pending study plan tasks - current completion rate is low";
            }
        }
        
        if ($student->avg_score < 50) {
            $recommendations[] = "Improve quiz performance - consider reviewing core concepts and practicing more";
        }
        
        if ($student->missed_tasks > 5) {
            $recommendations[] = "Address missed tasks - schedule time to catch up on overdue work";
        }
        
        if ($student->ready_score < 40) {
            $recommendations[] = "Urgent: Get additional academic support - current readiness level is below threshold";
        }
        
        return $recommendations;
    }

    private function getStrongAreas($student)
    {
        $strongAreas = [];
        
        if ($student->avg_score >= 80) $strongAreas[] = "Quiz Performance";
        if ($student->total_tasks > 0 && $student->completed_tasks / $student->total_tasks >= 0.7) $strongAreas[] = "Task Completion";
        if ($student->studyPlans->count() >= 2) $strongAreas[] = "Study Planning";
        if ($student->missed_tasks === 0 && $student->total_tasks > 0) $strongAreas[] = "Consistency";
        
        return $strongAreas;
    }

    private function getImprovementAreas($student)
    {
        $improvementAreas = [];
        
        if ($student->avg_score < 60) $improvementAreas[] = "Quiz Scores";
        if ($student->total_tasks > 0 && $student->completed_tasks / $student->total_tasks < 0.5) $improvementAreas[] = "Task Completion Rate";
        if ($student->missed_tasks > 0) $improvementAreas[] = "Reduce Missed Tasks";
        if ($student->studyPlans->count() === 0) $improvementAreas[] = "Create Study Plan";
        
        return $improvementAreas;
    }

    private function getDepartmentReadiness($students)
    {
        $departments = [];
        
        foreach ($students as $student) {
            if (!$student->dept_id) continue;
            
            if (!isset($departments[$student->dept_id])) {
                $deptStudents = $students->where('dept_id', $student->dept_id);
                $departments[$student->dept_id] = [
                    'name' => $student->dept?->name ?? 'Unknown',
                    'average_score' => round($deptStudents->avg('ready_score') ?? 0, 1),
                    'total_students' => $deptStudents->count(),
                    'ready_percentage' => $deptStudents->where('ready_score', '>=', 70)->count(),
                    'needs_support_count' => $deptStudents->where('ready_score', '<', 40)->count(),
                ];
            }
        }
        
        return array_values($departments);
    }

    /**
     * GET /admin/study-analytics/study-time
     *
     * Admin endpoint: active study time, session count, and notes completed
     * per department. Drives the "Study" tab on the CMS engagement page.
     */
    public function studyTimeByDepartment(Request $request): \Illuminate\Http\JsonResponse
    {
        try {
            [$dateFrom, $dateTo] = $this->resolveDateRange($request);

            $rows = DB::table('reading_sessions')
                ->join('study_materials', 'reading_sessions.study_material_id', '=', 'study_materials.id')
                ->join('departments', 'study_materials.department_id', '=', 'departments.id')
                ->where('reading_sessions.status', 'completed')
                ->where('reading_sessions.active_seconds', '>', 0)
                ->whereDate('reading_sessions.started_at', '>=', $dateFrom)
                ->whereDate('reading_sessions.started_at', '<=', $dateTo)
                ->select(
                    'departments.id as dept_id',
                    'departments.name as dept_name',
                    DB::raw('COUNT(DISTINCT reading_sessions.id) as session_count'),
                    DB::raw('SUM(reading_sessions.active_seconds) as total_active_seconds'),
                    DB::raw('ROUND(AVG(reading_sessions.active_seconds), 0) as avg_session_seconds'),
                    DB::raw('COUNT(DISTINCT reading_sessions.user_id) as unique_students'),
                    DB::raw('SUM(CASE WHEN reading_sessions.progress_percent >= 80 THEN 1 ELSE 0 END) as notes_completed')
                )
                ->groupBy('departments.id', 'departments.name')
                ->orderBy('total_active_seconds', 'desc')
                ->get();

            // Totals
            $totals = [
                'total_active_seconds' => $rows->sum('total_active_seconds'),
                'total_sessions' => $rows->sum('session_count'),
                'total_notes_completed' => $rows->sum('notes_completed'),
                'avg_session_seconds' => $rows->sum('session_count') > 0
                    ? round($rows->sum('total_active_seconds') / $rows->sum('session_count'))
                    : 0,
                'departments_with_activity' => $rows->count(),
            ];

            return response()->json([
                'success' => true,
                'data' => [
                    'departments' => $rows,
                    'totals' => $totals,
                    'period' => ['from' => $dateFrom, 'to' => $dateTo],
                ],
            ]);
        } catch (\Exception $e) {
            Log::error('StudyAdmin::studyTimeByDepartment error: ' . $e->getMessage());
            return response()->json(['message' => 'Failed to fetch study time analytics'], 500);
        }
    }

    /** Convert a period slug (or explicit from/to) into a [dateFrom, dateTo] pair. */
    private function resolveDateRange(Request $request): array
    {
        $dateFrom = $request->input('date_from');
        $dateTo = $request->input('date_to');
        if ($dateFrom && $dateTo) return [$dateFrom, $dateTo];

        $period = $request->input('period', 'this_month');
        $now = now();
        return match ($period) {
            'today'      => [$now->toDateString(), $now->toDateString()],
            'yesterday'  => [$now->subDay()->toDateString(), $now->subDay()->toDateString()],
            'this_week'  => [$now->startOfWeek()->toDateString(), $now->toDateString()],
            'last_week'  => [$now->copy()->subWeek()->startOfWeek()->toDateString(), $now->copy()->subWeek()->endOfWeek()->toDateString()],
            'this_month' => [$now->startOfMonth()->toDateString(), $now->toDateString()],
            'last_month' => [$now->copy()->subMonth()->startOfMonth()->toDateString(), $now->copy()->subMonth()->endOfMonth()->toDateString()],
            'this_year'  => [$now->startOfYear()->toDateString(), $now->toDateString()],
            'last_year'  => [$now->copy()->subYear()->startOfYear()->toDateString(), $now->copy()->subYear()->endOfYear()->toDateString()],
            default      => [$now->subDays(30)->toDateString(), $now->toDateString()],
        };
    }
}
