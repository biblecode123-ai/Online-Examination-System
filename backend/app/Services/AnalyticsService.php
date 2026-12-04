<?php

namespace App\Services;

use App\Models\Exam;
use App\Models\ExamCategory;
use App\Models\ExamAttempt;
use App\Models\Question;
use App\Models\Topic;
use App\Models\StudentAnswer;
use App\Models\Subscription;
use App\Models\SubscriptionPayment;
use App\Models\Payment;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class AnalyticsService
{
    public function getDashboard(): array
    {
        return [
            'overview' => $this->getOverviewStats(),
            'exams' => $this->getExamStats(),
            'questions' => $this->getQuestionStats(),
            'users' => $this->getUserStats(),
        ];
    }

    private function getOverviewStats(): array
    {
        $totalExams = Exam::count();
        $totalQuestions = Question::count();
        $totalAttempts = ExamAttempt::count();
        $totalUsers = User::whereHas('role', function ($q) {
            $q->whereIn('slug', ['student', 'admin']);
        })->count();
        $totalCategories = ExamCategory::count();

        $activeExams = Exam::where('is_active', true)->count();

        return [
            'total_exams' => $totalExams,
            'active_exams' => $activeExams,
            'total_questions' => $totalQuestions,
            'total_attempts' => $totalAttempts,
            'total_users' => $totalUsers,
            'total_categories' => $totalCategories,
        ];
    }

    public function getExamAnalytics(): array
    {
        return [
            'by_category' => $this->getCategoryAttemptStats(),
            'exams' => $this->getExamAttemptStats(),
            'daily' => $this->getDailyAttemptStats(),
        ];
    }

    private function getCategoryAttemptStats(): array
    {
        return ExamCategory::withCount(['exams' => function ($query) {
            $query->withCount('examAttempts');
        }])->get()->map(function ($category) {
            $attempts = ExamAttempt::whereHas('exam', function ($query) use ($category) {
                $query->where('category_id', $category->id);
            })->count();

            $distinctStudents = ExamAttempt::whereHas('exam', function ($query) use ($category) {
                $query->where('category_id', $category->id);
            })->distinct('user_id')->count('user_id');

            return [
                'id' => $category->id,
                'name' => $category->name,
                'slug' => $category->slug,
                'total_attempts' => $attempts,
                'distinct_students' => $distinctStudents,
                'exams_count' => $category->exams_count ?? $category->exams->count(),
            ];
        })->sortByDesc('total_attempts')->values()->toArray();
    }

    private function getExamAttemptStats(): array
    {
        return Exam::with('category')
            ->withCount('examAttempts')
            ->get()
            ->map(function ($exam) {
                $distinctStudents = ExamAttempt::where('exam_id', $exam->id)
                    ->distinct('user_id')
                    ->count('user_id');

                $completedAttempts = ExamAttempt::where('exam_id', $exam->id)
                    ->where('status', 'completed')
                    ->count();

                $avgScore = ExamAttempt::where('exam_id', $exam->id)
                    ->whereNotNull('score')
                    ->avg('score');

                $lastAttempt = ExamAttempt::where('exam_id', $exam->id)
                    ->latest()
                    ->first();

                return [
                    'id' => $exam->id,
                    'title' => $exam->exam_title,
                    'category' => $exam->category->name ?? 'Unknown',
                    'category_slug' => $exam->category->slug ?? 'unknown',
                    'total_attempts' => $exam->exam_attempts_count ?? 0,
                    'completed_attempts' => $completedAttempts,
                    'distinct_students' => $distinctStudents,
                    'average_score' => $avgScore ? round($avgScore, 1) : null,
                    'last_attempt_at' => $lastAttempt?->created_at?->toISOString(),
                    'is_active' => $exam->is_active,
                ];
            })
            ->sortByDesc('total_attempts')
            ->values()
            ->toArray();
    }

    /**
     * Get score distribution for histograms.
     */
    public function getScoreDistribution(): array
    {
        $ranges = [
            '0-20' => [0, 20],
            '21-40' => [21, 40],
            '41-60' => [41, 60],
            '61-80' => [61, 80],
            '81-100' => [81, 100],
        ];

        $distribution = [];

        foreach ($ranges as $label => $range) {
            $count = ExamAttempt::whereBetween('score', $range)->count();
            $distribution[] = [
                'range' => $label,
                'count' => $count,
            ];
        }

        return $distribution;
    }

    private function getDailyAttemptStats(int $days = 30): array
    {
        $startDate = Carbon::now()->subDays($days)->startOfDay();
        
        return ExamAttempt::select(
            DB::raw('DATE(created_at) as date'),
            DB::raw('COUNT(*) as total_attempts'),
            DB::raw('COUNT(DISTINCT user_id) as unique_students')
        )
            ->where('created_at', '>=', $startDate)
            ->groupBy(DB::raw('DATE(created_at)'))
            ->orderBy('date', 'asc')
            ->get()
            ->map(function ($row) {
                return [
                    'date' => $row->date,
                    'total_attempts' => (int) $row->total_attempts,
                    'unique_students' => (int) $row->unique_students,
                ];
            })
            ->toArray();
    }

    public function getQuestionAnalytics(): array
    {
        return [
            'summary' => $this->getQuestionSummary(),
            'by_category' => $this->getQuestionCategoryStats(),
            'performance' => $this->getQuestionPerformance(),
            'failed_questions' => $this->getMostFailedQuestions(10),
            'easy_questions' => $this->getMostEasyQuestions(10),
        ];
    }

    private function getQuestionCategoryStats(): array
    {
        return ExamCategory::withCount('questions')
            ->get()
            ->map(function ($category) {
                return [
                    'id' => $category->id,
                    'name' => $category->name,
                    'questions_count' => $category->questions_count ?? 0,
                ];
            })
            ->sortByDesc('questions_count')
            ->values()
            ->toArray();
    }

    private function getQuestionSummary(): array
    {
        $totalQuestions = Question::count();
        $approvedQuestions = Question::where('approved', true)->count();
        $pendingQuestions = Question::where('approved', false)->count();

        return [
            'total' => $totalQuestions,
            'approved' => $approvedQuestions,
            'pending' => $pendingQuestions,
        ];
    }

    private function getQuestionPerformance(): array
    {
        return Question::with('topic')
            ->get()
            ->map(function ($question) {
                $stats = StudentAnswer::where('question_id', $question->id)
                    ->select(
                        DB::raw('COUNT(*) as total_attempts'),
                        DB::raw('SUM(CASE WHEN is_correct = 1 THEN 1 ELSE 0 END) as correct_count'),
                        DB::raw('SUM(CASE WHEN is_correct = 0 THEN 1 ELSE 0 END) as wrong_count')
                    )
                    ->first();

                $totalAttempts = $stats->total_attempts ?? 0;
                $correctCount = $stats->correct_count ?? 0;
                $successRate = $totalAttempts > 0 ? ($correctCount / $totalAttempts) * 100 : 0;

                return [
                    'id' => $question->id,
                    'question_text' => substr($question->question_text, 0, 100),
                    'topic' => $question->topic->topic_name ?? 'No Topic',
                    'topic_id' => $question->topic_id,
                    'total_attempts' => (int) $totalAttempts,
                    'correct_answers' => (int) $correctCount,
                    'wrong_answers' => (int) ($stats->wrong_count ?? 0),
                    'success_rate' => round($successRate, 1),
                ];
            })
            ->filter(function ($q) {
                return $q['total_attempts'] > 0;
            })
            ->sortByDesc('total_attempts')
            ->take(50)
            ->values()
            ->toArray();
    }

    public function getMostFailedQuestions(int $limit = 10): array
    {
        return Question::with('topic')
            ->get()
            ->map(function ($question) {
                $stats = StudentAnswer::where('question_id', $question->id)
                    ->select(
                        DB::raw('COUNT(*) as total_attempts'),
                        DB::raw('SUM(CASE WHEN is_correct = 0 THEN 1 ELSE 0 END) as wrong_count')
                    )
                    ->first();

                $totalAttempts = $stats->total_attempts ?? 0;
                $wrongCount = $stats->wrong_count ?? 0;
                $failureRate = $totalAttempts > 0 ? ($wrongCount / $totalAttempts) * 100 : 0;

                return [
                    'id' => $question->id,
                    'question_text' => substr($question->question_text, 0, 100),
                    'topic' => $question->topic->topic_name ?? 'No Topic',
                    'total_attempts' => (int) $totalAttempts,
                    'wrong_answers' => (int) $wrongCount,
                    'failure_rate' => round($failureRate, 1),
                ];
            })
            ->filter(function ($q) {
                return $q['total_attempts'] >= 5;
            })
            ->sortByDesc('failure_rate')
            ->take($limit)
            ->values()
            ->toArray();
    }

    public function getMostEasyQuestions(int $limit = 10): array
    {
        return Question::with('topic')
            ->get()
            ->map(function ($question) {
                $stats = StudentAnswer::where('question_id', $question->id)
                    ->select(
                        DB::raw('COUNT(*) as total_attempts'),
                        DB::raw('SUM(CASE WHEN is_correct = 1 THEN 1 ELSE 0 END) as correct_count')
                    )
                    ->first();

                $totalAttempts = $stats->total_attempts ?? 0;
                $correctCount = $stats->correct_count ?? 0;
                $successRate = $totalAttempts > 0 ? ($correctCount / $totalAttempts) * 100 : 0;

                return [
                    'id' => $question->id,
                    'question_text' => substr($question->question_text, 0, 100),
                    'topic' => $question->topic->topic_name ?? 'No Topic',
                    'total_attempts' => (int) $totalAttempts,
                    'correct_answers' => (int) $correctCount,
                    'success_rate' => round($successRate, 1),
                ];
            })
            ->filter(function ($q) {
                return $q['total_attempts'] >= 5;
            })
            ->sortByDesc('success_rate')
            ->take($limit)
            ->values()
            ->toArray();
    }

    public function getTopicAnalytics(): array
    {
        return [
            'topics' => $this->getTopicStats(),
            'weak_topics' => $this->getWeakTopics(10),
            'strong_topics' => $this->getStrongTopics(10),
        ];
    }

    private function getTopicStats(): array
    {
        return Topic::withCount('questions')
            ->get()
            ->map(function ($topic) {
                $questionIds = Question::where('topic_id', $topic->id)->pluck('id');
                
                $stats = StudentAnswer::whereIn('question_id', $questionIds)
                    ->select(
                        DB::raw('COUNT(*) as total_attempts'),
                        DB::raw('SUM(CASE WHEN is_correct = 1 THEN 1 ELSE 0 END) as correct_count')
                    )
                    ->first();

                $totalAttempts = $stats->total_attempts ?? 0;
                $correctCount = $stats->correct_count ?? 0;
                $successRate = $totalAttempts > 0 ? ($correctCount / $totalAttempts) * 100 : 0;

                return [
                    'id' => $topic->id,
                    'name' => $topic->topic_name,
                    'questions_count' => $topic->questions_count ?? 0,
                    'total_attempts' => (int) $totalAttempts,
                    'correct_answers' => (int) $correctCount,
                    'success_rate' => round($successRate, 1),
                ];
            })
            ->sortByDesc('questions_count')
            ->values()
            ->toArray();
    }

    private function getWeakTopics(int $limit = 10): array
    {
        return Topic::withCount('questions')
            ->get()
            ->map(function ($topic) {
                $questionIds = Question::where('topic_id', $topic->id)->pluck('id');
                
                $stats = StudentAnswer::whereIn('question_id', $questionIds)
                    ->select(
                        DB::raw('COUNT(*) as total_attempts'),
                        DB::raw('SUM(CASE WHEN is_correct = 0 THEN 1 ELSE 0 END) as wrong_count')
                    )
                    ->first();

                $totalAttempts = $stats->total_attempts ?? 0;
                $wrongCount = $stats->wrong_count ?? 0;
                $failureRate = $totalAttempts > 0 ? ($wrongCount / $totalAttempts) * 100 : 0;

                return [
                    'id' => $topic->id,
                    'name' => $topic->topic_name,
                    'questions_count' => $topic->questions_count ?? 0,
                    'total_attempts' => (int) $totalAttempts,
                    'wrong_answers' => (int) $wrongCount,
                    'failure_rate' => round($failureRate, 1),
                ];
            })
            ->filter(function ($t) {
                return $t['total_attempts'] >= 10;
            })
            ->sortByDesc('failure_rate')
            ->take($limit)
            ->values()
            ->toArray();
    }

    private function getStrongTopics(int $limit = 10): array
    {
        return Topic::withCount('questions')
            ->get()
            ->map(function ($topic) {
                $questionIds = Question::where('topic_id', $topic->id)->pluck('id');
                
                $stats = StudentAnswer::whereIn('question_id', $questionIds)
                    ->select(
                        DB::raw('COUNT(*) as total_attempts'),
                        DB::raw('SUM(CASE WHEN is_correct = 1 THEN 1 ELSE 0 END) as correct_count')
                    )
                    ->first();

                $totalAttempts = $stats->total_attempts ?? 0;
                $correctCount = $stats->correct_count ?? 0;
                $successRate = $totalAttempts > 0 ? ($correctCount / $totalAttempts) * 100 : 0;

                return [
                    'id' => $topic->id,
                    'name' => $topic->topic_name,
                    'questions_count' => $topic->questions_count ?? 0,
                    'total_attempts' => (int) $totalAttempts,
                    'correct_answers' => (int) $correctCount,
                    'success_rate' => round($successRate, 1),
                ];
            })
            ->filter(function ($t) {
                return $t['total_attempts'] >= 10;
            })
            ->sortByDesc('success_rate')
            ->take($limit)
            ->values()
            ->toArray();
    }

    public function getContentAnalytics(): array
    {
        $totalQuestions = Question::count();
        
        $questionsPerExam = Exam::withCount('questions')
            ->get()
            ->map(function ($exam) {
                return [
                    'exam_id' => $exam->id,
                    'exam_title' => $exam->exam_title,
                    'questions_count' => $exam->questions_count ?? 0,
                ];
            })
            ->sortByDesc('questions_count')
            ->take(20)
            ->values()
            ->toArray();

        return [
            'total_questions' => $totalQuestions,
            'questions_per_exam' => $questionsPerExam,
        ];
    }

    public function getUserAnalytics(): array
    {
        $totalStudents = User::whereHas('role', function ($q) {
            $q->whereIn('slug', ['student', 'admin']);
        })->count();
        $activeSubscribersIds = Subscription::where('status', 'active')
            ->where('end_date', '>=', Carbon::now())
            ->distinct('user_id')
            ->pluck('user_id');

        $premiumUsers = User::whereHas('role', function ($q) {
                $q->where('slug', 'student');
            })
            ->where(function($query) use ($activeSubscribersIds) {
                $query->where('is_premium', true)
                      ->orWhereIn('id', $activeSubscribersIds);
            })
            ->count();
            
        $freeUsers = User::whereHas('role', function ($q) {
                $q->where('slug', 'student');
            })->count() - $premiumUsers;
        
        $activeUsers = User::whereHas('role', function ($q) {
                $q->where('slug', 'student');
            })
            ->where('is_active', true)
            ->count();

        $activeSubscribers = count($activeSubscribersIds);

        return [
            'total_users' => $totalStudents,
            'premium_users' => $premiumUsers,
            'free_users' => $freeUsers,
            'premium_percentage' => $totalStudents > 0 ? round(($premiumUsers / $totalStudents) * 100, 1) : 0,
            'active_users' => $activeUsers,
            'active_subscribers' => $activeSubscribers,
        ];
    }

    public function getRevenueAnalytics(): array
    {
        $manualRevenue = SubscriptionPayment::where('status', 'approved')
            ->sum('amount');
            
        $autoRevenue = Payment::where('payment_status', 'completed')
            ->sum('amount');

        $totalRevenue = $manualRevenue + $autoRevenue;

        $pendingPayments = SubscriptionPayment::where('status', 'pending')
            ->sum('amount') + Payment::where('payment_status', 'pending')->sum('amount');

        $revenuePerDay = SubscriptionPayment::where('status', 'approved')
            ->select(
                DB::raw('DATE(created_at) as date'),
                DB::raw('SUM(amount) as total')
            )
            ->groupBy(DB::raw('DATE(created_at)'))
            ->orderBy('date', 'desc')
            ->limit(30)
            ->get()
            ->map(function ($payment) {
                return [
                    'date' => $payment->date,
                    'amount' => (float) $payment->total,
                ];
            })
            ->toArray();

        $paymentsPerPlan = SubscriptionPayment::where('status', 'approved')
            ->join('plans', 'subscription_payments.plan_id', '=', 'plans.id')
            ->select(
                'plans.name',
                DB::raw('COUNT(*) as count'),
                DB::raw('SUM(subscription_payments.amount) as total')
            )
            ->groupBy('plans.id', 'plans.name')
            ->get()
            ->map(function ($payment) {
                return [
                    'plan_name' => $payment->name,
                    'count' => (int) $payment->count,
                    'total' => (float) $payment->total,
                ];
            })
            ->toArray();

        return [
            'total_revenue' => (float) $totalRevenue,
            'pending_payments' => (float) $pendingPayments,
            'revenue_per_day' => $revenuePerDay,
            'revenue_per_plan' => $paymentsPerPlan,
        ];
    }

    private function getExamStats(): array
    {
        $activeExams = Exam::where('is_active', true)->count();
        $inactiveExams = Exam::where('is_active', false)->count();
        
        return [
            'active' => $activeExams,
            'inactive' => $inactiveExams,
            'total' => $activeExams + $inactiveExams,
        ];
    }

    private function getQuestionStats(): array
    {
        $approved = Question::where('approved', true)->count();
        $pending = Question::where('approved', false)->count();
        
        return [
            'approved' => $approved,
            'pending' => $pending,
            'total' => $approved + $pending,
        ];
    }

    private function getUserStats(): array
    {
        $students = User::whereHas('role', function ($q) { $q->where('slug', 'student'); })->count();
        $teachers = User::whereHas('role', function ($q) { $q->where('slug', 'teacher'); })->count();
        $admins = User::whereHas('role', function ($q) { $q->where('slug', 'admin'); })->count();
        
        return [
            'students' => $students,
            'teachers' => $teachers,
            'admins' => $admins,
            'total' => $students + $admins,
        ];
    }
}
