<?php

namespace App\Services;

use App\Models\ExamAttempt;
use App\Models\Question;
use App\Models\StudentAnswer;
use App\Models\Topic;
use Illuminate\Support\Facades\DB;

class StudentPerformanceService
{
    private ?int $studentId;
    private int $minAttemptsThreshold = 5;
    private int $globalMinAttempts = 20;

    public function __construct(?int $studentId = null)
    {
        $this->studentId = $studentId;
    }

    public function setStudentId(int $studentId): self
    {
        $this->studentId = $studentId;
        return $this;
    }

    public function getPerformance(?int $studentId = null): array
    {
        $studentId = $studentId ?? $this->studentId;
        
        if (!$studentId) {
            return ['error' => 'Student ID required'];
        }

        return [
            'overall_performance' => $this->getOverallPerformance($studentId),
            'topic_analysis' => $this->getTopicAnalysis($studentId),
            'weak_topics' => $this->getWeakTopics($studentId),
            'strong_topics' => $this->getStrongTopics($studentId),
            'question_type_analysis' => $this->getQuestionTypeAnalysis($studentId),
            'recommendations' => $this->generateRecommendations($studentId),
            'challenge_questions' => $this->getChallengeQuestions($studentId),
        ];
    }

    private function getOverallPerformance(int $studentId): array
    {
        $stats = StudentAnswer::whereHas('attempt', function ($query) use ($studentId) {
            $query->where('user_id', $studentId);
        })
        ->select(
            DB::raw('COUNT(*) as total_attempted'),
            DB::raw('SUM(CASE WHEN is_correct = 1 THEN 1 ELSE 0 END) as correct_count'),
            DB::raw('SUM(CASE WHEN is_correct = 0 THEN 1 ELSE 0 END) as wrong_count')
        )
        ->first();

        $total = $stats->total_attempted ?? 0;
        $correct = $stats->correct_count ?? 0;
        $wrong = $stats->wrong_count ?? 0;
        $accuracy = $total > 0 ? round(($correct / $total) * 100, 1) : 0;

        return [
            'total_questions_attempted' => (int) $total,
            'correct_answers' => (int) $correct,
            'wrong_answers' => (int) $wrong,
            'accuracy_percentage' => $accuracy,
        ];
    }

    private function getTopicAnalysis(int $studentId): array
    {
        $questionIds = Question::whereNotNull('topic_id')->pluck('id');
        
        $topics = Topic::whereNotNull('topic_name')->get();
        
        $result = [];
        
        foreach ($topics as $topic) {
            $topicQuestionIds = Question::where('topic_id', $topic->id)->pluck('id');
            
            if ($topicQuestionIds->isEmpty()) {
                continue;
            }

            $stats = StudentAnswer::whereHas('attempt', function ($query) use ($studentId) {
                $query->where('user_id', $studentId);
            })
            ->whereIn('question_id', $topicQuestionIds)
            ->select(
                DB::raw('COUNT(*) as total_attempted'),
                DB::raw('SUM(CASE WHEN is_correct = 1 THEN 1 ELSE 0 END) as correct_count'),
                DB::raw('SUM(CASE WHEN is_correct = 0 THEN 1 ELSE 0 END) as wrong_count')
            )
            ->first();

            $total = $stats->total_attempted ?? 0;
            if ($total == 0) {
                continue;
            }

            $correct = $stats->correct_count ?? 0;
            $wrong = $stats->wrong_count ?? 0;
            $accuracy = round(($correct / $total) * 100, 1);

            $classification = 'average';
            if ($accuracy >= 80) {
                $classification = 'strong';
            } elseif ($accuracy < 50) {
                $classification = 'weak';
            }

            $result[] = [
                'topic_id' => $topic->id,
                'topic_name' => $topic->topic_name,
                'total_attempted' => (int) $total,
                'correct_answers' => (int) $correct,
                'wrong_answers' => (int) $wrong,
                'accuracy_percentage' => $accuracy,
                'classification' => $classification,
            ];
        }

        usort($result, function ($a, $b) {
            return $b['total_attempted'] - $a['total_attempted'];
        });

        return $result;
    }

    private function getWeakTopics(int $studentId): array
    {
        $topicAnalysis = $this->getTopicAnalysis($studentId);
        
        return array_values(array_filter($topicAnalysis, function ($topic) {
            return $topic['classification'] === 'weak';
        }));
    }

    private function getStrongTopics(int $studentId): array
    {
        $topicAnalysis = $this->getTopicAnalysis($studentId);
        
        return array_values(array_filter($topicAnalysis, function ($topic) {
            return $topic['classification'] === 'strong';
        }));
    }

    private function getQuestionTypeAnalysis(int $studentId): array
    {
        $types = StudentAnswer::whereHas('attempt', function ($query) use ($studentId) {
            $query->where('user_id', $studentId);
        })
        ->join('questions', 'student_answers.question_id', '=', 'questions.id')
        ->select(
            'questions.question_type',
            DB::raw('COUNT(*) as total_attempted'),
            DB::raw('SUM(CASE WHEN student_answers.is_correct = 1 THEN 1 ELSE 0 END) as correct_count')
        )
        ->groupBy('questions.question_type')
        ->get();

        $result = [];
        $strongestType = null;
        $weakestType = null;
        $strongestAccuracy = 0;
        $weakestAccuracy = 100;

        foreach ($types as $type) {
            $total = $type->total_attempted;
            $correct = $type->correct_count ?? 0;
            $accuracy = $total > 0 ? round(($correct / $total) * 100, 1) : 0;

            if ($total >= $this->minAttemptsThreshold) {
                if ($accuracy > $strongestAccuracy) {
                    $strongestAccuracy = $accuracy;
                    $strongestType = $type->question_type;
                }
                if ($accuracy < $weakestAccuracy) {
                    $weakestAccuracy = $accuracy;
                    $weakestType = $type->question_type;
                }
            }

            $result[] = [
                'question_type' => $type->question_type,
                'total_attempted' => (int) $total,
                'correct_answers' => (int) $correct,
                'wrong_answers' => (int) ($total - $correct),
                'accuracy_percentage' => $accuracy,
            ];
        }

        usort($result, function ($a, $b) {
            return $b['total_attempted'] - $a['total_attempted'];
        });

        return [
            'types' => $result,
            'strongest_type' => $strongestType,
            'strongest_accuracy' => $strongestAccuracy,
            'weakest_type' => $weakestType,
            'weakest_accuracy' => $weakestAccuracy,
        ];
    }

    private function generateRecommendations(int $studentId): array
    {
        $recommendations = [];
        
        $weakTopics = $this->getWeakTopics($studentId);
        foreach ($weakTopics as $topic) {
            $recommendations[] = [
                'type' => 'weak_topic',
                'message' => "Focus more on {$topic['topic_name']} ({$topic['accuracy_percentage']}% accuracy)",
                'topic_id' => $topic['topic_id'],
                'topic_name' => $topic['topic_name'],
                'accuracy' => $topic['accuracy_percentage'],
                'action' => 'Practice more questions in this topic',
            ];
        }

        $strongTopics = $this->getStrongTopics($studentId);
        foreach ($strongTopics as $topic) {
            $recommendations[] = [
                'type' => 'strong_topic',
                'message' => "You are strong in {$topic['topic_name']} ({$topic['accuracy_percentage']}% accuracy)",
                'topic_id' => $topic['topic_id'],
                'topic_name' => $topic['topic_name'],
                'accuracy' => $topic['accuracy_percentage'],
                'action' => 'Great job! Keep practicing to maintain your skills',
            ];
        }

        $typeAnalysis = $this->getQuestionTypeAnalysis($studentId);
        if ($typeAnalysis['weakest_type']) {
            $recommendations[] = [
                'type' => 'weak_question_type',
                'message' => "You struggle with {$typeAnalysis['weakest_type']} questions ({$typeAnalysis['weakest_accuracy']}% accuracy)",
                'question_type' => $typeAnalysis['weakest_type'],
                'accuracy' => $typeAnalysis['weakest_accuracy'],
                'action' => 'Practice more ' . $typeAnalysis['weakest_type'] . ' questions',
            ];
        }

        if ($typeAnalysis['strongest_type']) {
            $recommendations[] = [
                'type' => 'strong_question_type',
                'message' => "You excel at {$typeAnalysis['strongest_type']} questions ({$typeAnalysis['strongest_accuracy']}% accuracy)",
                'question_type' => $typeAnalysis['strongest_type'],
                'accuracy' => $typeAnalysis['strongest_accuracy'],
                'action' => 'Great performance! Keep it up',
            ];
        }

        return $recommendations;
    }

    public function getChallengeQuestions(?int $studentId = null, string $mode = 'weak_topics'): array
    {
        $studentId = $studentId ?? $this->studentId;
        
        $globalStats = Question::whereNotNull('topic_id')
            ->whereNotNull('question_type')
            ->where('approved', true)
            ->withCount(['studentAnswers as total_attempts' => function ($query) {
                $query->whereNotNull('is_correct');
            }])
            ->withCount(['studentAnswers as wrong_answers' => function ($query) {
                $query->where('is_correct', false);
            }])
            ->having('total_attempts', '>=', $this->globalMinAttempts)
            ->get()
            ->map(function ($question) {
                $total = $question->total_attempts ?? 0;
                $wrong = $question->wrong_answers ?? 0;
                $failureRate = $total > 0 ? round(($wrong / $total) * 100, 1) : 0;
                
                return [
                    'question_id' => $question->id,
                    'question_text' => substr($question->question_text, 0, 100),
                    'topic' => $question->topic->topic_name ?? 'Unknown',
                    'topic_id' => $question->topic_id,
                    'question_type' => $question->question_type,
                    'total_attempts' => (int) $total,
                    'wrong_answers' => (int) $wrong,
                    'failure_rate' => $failureRate,
                ];
            })
            ->sortByDesc('failure_rate')
            ->take(30)
            ->values()
            ->toArray();

        if ($mode === 'global') {
            return $globalStats;
        }

        if ($mode === 'weak_topics' && $studentId) {
            $weakTopicIds = array_column($this->getWeakTopics($studentId), 'topic_id');
            
            if (empty($weakTopicIds)) {
                return $globalStats;
            }

            return array_values(array_filter($globalStats, function ($q) use ($weakTopicIds) {
                return in_array($q['topic_id'], $weakTopicIds);
            }));
        }

        if ($mode === 'mixed' && $studentId) {
            $weakTopics = $this->getWeakTopics($studentId);
            $weakTopicIds = array_column($weakTopics, 'topic_id');
            
            $hardQuestions = array_filter($globalStats, function ($q) use ($weakTopicIds) {
                return in_array($q['topic_id'], $weakTopicIds);
            });
            
            $randomQuestions = array_filter($globalStats, function ($q) use ($weakTopicIds) {
                return !in_array($q['topic_id'], $weakTopicIds);
            });

            $challengeQuestions = array_slice($hardQuestions, 0, 10);
            $randomSlice = array_slice($randomQuestions, 0, 5);
            
            return array_values(array_merge($challengeQuestions, $randomSlice));
        }

        return $globalStats;
    }

    public function searchTopicPerformance(int $studentId, string $searchTerm): array
    {
        $topicAnalysis = $this->getTopicAnalysis($studentId);
        
        $matchingTopics = array_filter($topicAnalysis, function ($topic) use ($searchTerm) {
            return stripos($topic['topic_name'], $searchTerm) !== false;
        });

        $result = [];
        foreach ($matchingTopics as $topic) {
            $recommendation = 'average';
            if ($topic['accuracy_percentage'] < 50) {
                $recommendation = 'weak';
            } elseif ($topic['accuracy_percentage'] >= 80) {
                $recommendation = 'strong';
            }

            $result[] = [
                'topic_id' => $topic['topic_id'],
                'topic_name' => $topic['topic_name'],
                'total_attempted' => $topic['total_attempted'],
                'accuracy_percentage' => $topic['accuracy_percentage'],
                'recommendation' => $recommendation,
                'feedback' => $recommendation === 'weak' 
                    ? 'Practice more to improve your understanding'
                    : 'You are doing well!',
            ];
        }

        return $result;
    }

    /**
     * Get Real Exam performance overview statistics
     */
    public function getRealExamOverview(int $studentId): array
    {
        // Query only Real Exam attempts (source = 'real_exam')
        $query = ExamAttempt::where('user_id', $studentId)
            ->where('source', 'real_exam');

        $totalAttempts = $query->count();

        if ($totalAttempts === 0) {
            return [
                'total_attempts' => 0,
                'completed_attempts' => 0,
                'passed_exams' => 0,
                'failed_exams' => 0,
                'average_score' => 0,
                'total_correct' => 0,
                'total_incorrect' => 0,
                'total_unanswered' => 0,
            ];
        }

        $completedAttempts = (clone $query)
            ->whereIn('attempt_status', ['submitted', 'completed', 'graded'])
            ->count();

        $passedExams = (clone $query)
            ->whereIn('attempt_status', ['submitted', 'completed', 'graded'])
            ->where('passed', true)
            ->count();

        $failedExams = (clone $query)
            ->whereIn('attempt_status', ['submitted', 'completed', 'graded'])
            ->where('passed', false)
            ->count();

        // Calculate average score from completed attempts
        $avgScore = (clone $query)
            ->whereIn('attempt_status', ['submitted', 'completed', 'graded'])
            ->whereNotNull('score')
            ->avg('score');

        // Get answer statistics
        $answerStats = StudentAnswer::whereHas('attempt', function ($q) use ($studentId) {
            $q->where('user_id', $studentId)->where('source', 'real_exam');
        })
        ->select(
            DB::raw('SUM(CASE WHEN is_correct = 1 THEN 1 ELSE 0 END) as total_correct'),
            DB::raw('SUM(CASE WHEN is_correct = 0 THEN 1 ELSE 0 END) as total_incorrect'),
            DB::raw('SUM(CASE WHEN is_correct IS NULL THEN 1 ELSE 0 END) as total_unanswered')
        )
        ->first();

        return [
            'total_attempts' => $totalAttempts,
            'completed_attempts' => $completedAttempts,
            'passed_exams' => $passedExams,
            'failed_exams' => $failedExams,
            'average_score' => round($avgScore ?? 0, 2),
            'total_correct' => (int) ($answerStats->total_correct ?? 0),
            'total_incorrect' => (int) ($answerStats->total_incorrect ?? 0),
            'total_unanswered' => (int) ($answerStats->total_unanswered ?? 0),
        ];
    }

    /**
     * Get paginated Real Exam attempt history
     */
    public function getRealExamHistory(int $studentId, int $page = 1, int $perPage = 15, ?string $status = null, ?string $search = null): array
    {
        $query = ExamAttempt::where('user_id', $studentId)
            ->where('source', 'real_exam')
            ->with(['exam.category', 'exam.department'])
            ->orderBy('created_at', 'desc');

        // Filter by status
        if ($status) {
            $query->where('attempt_status', $status);
        }

        // Search by exam title
        if ($search) {
            $query->whereHas('exam', function ($q) use ($search) {
                $q->where('exam_title', 'like', "%{$search}%");
            });
        }

        $total = $query->count();
        $attempts = $query->offset(($page - 1) * $perPage)
            ->limit($perPage)
            ->get();

        $results = $attempts->map(function ($attempt) {
            // Calculate duration
            $duration = null;
            if ($attempt->start_time && $attempt->end_time) {
                $duration = $attempt->start_time->diffInSeconds($attempt->end_time);
            } elseif ($attempt->start_time && $attempt->completed_at) {
                $duration = $attempt->start_time->diffInSeconds($attempt->completed_at);
            }

            // Get answer counts for this attempt
            $answerCounts = StudentAnswer::where('attempt_id', $attempt->id)
                ->select(
                    DB::raw('SUM(CASE WHEN is_correct = 1 THEN 1 ELSE 0 END) as correct'),
                    DB::raw('SUM(CASE WHEN is_correct = 0 THEN 1 ELSE 0 END) as incorrect'),
                    DB::raw('SUM(CASE WHEN is_correct IS NULL THEN 1 ELSE 0 END) as unanswered'),
                    DB::raw('COUNT(*) as answered')
                )
                ->first();

            $totalQuestions = $attempt->total_questions ?? 0;
            $answered = (int) ($answerCounts->answered ?? 0);
            $correct = (int) ($answerCounts->correct ?? 0);
            $incorrect = (int) ($answerCounts->incorrect ?? 0);
            $unanswered = (int) ($answerCounts->unanswered ?? 0);

            // Calculate percentage
            $score = $attempt->score ? (float) $attempt->score : 0;
            $maxMarks = $attempt->exam->total_points ?? 100;
            $percentage = $maxMarks > 0 ? round(($score / $maxMarks) * 100, 2) : 0;

            // Determine pass/fail result
            $passMark = $attempt->getEffectivePassMark();
            $passed = $attempt->getEffectivePassed();

            // Format status for display
            $statusDisplay = match($attempt->attempt_status) {
                'active' => 'In Progress',
                'submitted', 'completed', 'graded' => 'Submitted',
                'locked' => 'Locked',
                default => ucfirst($attempt->attempt_status),
            };

            // Add time_expired indicator
            if ($attempt->time_expired && $attempt->attempt_status === 'submitted') {
                $statusDisplay = 'Expired';
            }

            return [
                'attempt_id' => $attempt->id,
                'exam_name' => $attempt->exam->exam_title ?? 'Unknown Exam',
                'exam_category' => $attempt->exam->category->category_name ?? 'Real Exam',
                'department' => $attempt->exam->department->name ?? null,
                'university' => $attempt->exam->department->college->name ?? null,
                'attempt_date' => $attempt->start_time?->toIso8601String() ?? $attempt->created_at->toIso8601String(),
                'duration' => $duration, // in seconds
                'total_questions' => $totalQuestions,
                'answered' => $answered,
                'correct' => $correct,
                'incorrect' => $incorrect,
                'unanswered' => $unanswered,
                'score' => $score,
                'maximum_marks' => $maxMarks,
                'percentage' => $percentage,
                'pass_mark' => $passMark,
                'result' => $passed ? 'Passed' : 'Failed',
                'status' => $statusDisplay,
                'attempt_status' => $attempt->attempt_status,
            ];
        })->toArray();

        return [
            'data' => $results,
            'current_page' => $page,
            'per_page' => $perPage,
            'total' => $total,
            'last_page' => (int) ceil($total / $perPage),
        ];
    }

    /**
     * Get detailed Real Exam result for a specific attempt
     */
    public function getRealExamResult(int $studentId, int $attemptId): ?array
    {
        $attempt = ExamAttempt::where('id', $attemptId)
            ->where('user_id', $studentId)
            ->where('source', 'real_exam')
            ->with(['exam.category', 'exam.department', 'exam.department.college'])
            ->first();

        if (!$attempt) {
            return null;
        }

        // Don't expose answers for active attempts
        if ($attempt->attempt_status === 'active') {
            return [
                'attempt_id' => $attempt->id,
                'exam_title' => $attempt->exam->exam_title,
                'status' => 'In Progress',
                'attempt_status' => $attempt->attempt_status,
                'started_at' => $attempt->start_time?->toIso8601String(),
                'expires_at' => $attempt->expires_at?->toIso8601String(),
                'message' => 'This attempt is still in progress. Results will be available after submission.',
            ];
        }

        // Calculate duration
        $duration = null;
        if ($attempt->start_time && $attempt->end_time) {
            $duration = $attempt->start_time->diffInSeconds($attempt->end_time);
        } elseif ($attempt->start_time && $attempt->completed_at) {
            $duration = $attempt->start_time->diffInSeconds($attempt->completed_at);
        }

        // Get answer statistics
        $answerCounts = StudentAnswer::where('attempt_id', $attempt->id)
            ->select(
                DB::raw('SUM(CASE WHEN is_correct = 1 THEN 1 ELSE 0 END) as correct'),
                DB::raw('SUM(CASE WHEN is_correct = 0 THEN 1 ELSE 0 END) as incorrect'),
                DB::raw('SUM(CASE WHEN is_correct IS NULL THEN 1 ELSE 0 END) as unanswered'),
                DB::raw('COUNT(*) as answered')
            )
            ->first();

        $totalQuestions = $attempt->total_questions ?? 0;
        $answered = (int) ($answerCounts->answered ?? 0);
        $correct = (int) ($answerCounts->correct ?? 0);
        $incorrect = (int) ($answerCounts->incorrect ?? 0);
        $unanswered = (int) ($answerCounts->unanswered ?? 0);

        // Calculate score and percentage
        $score = $attempt->score ? (float) $attempt->score : 0;
        $maxMarks = $attempt->exam->total_points ?? 100;
        $percentage = $maxMarks > 0 ? round(($score / $maxMarks) * 100, 2) : 0;

        // Pass/fail
        $passMark = $attempt->getEffectivePassMark();
        $passed = $attempt->getEffectivePassed();

        // Get question-level details with answers
        $questionOrder = $attempt->question_order ?? [];
        $questionIds = !empty($questionOrder) ? $questionOrder : [];
        
        if (empty($questionIds)) {
            // Fallback: get all questions for this exam
            $questionIds = DB::table('exam_questions')
                ->where('exam_id', $attempt->exam_id)
                ->orderBy('order_number')
                ->pluck('question_id')
                ->toArray();
        }

        $questions = DB::table('questions')
            ->whereIn('id', $questionIds)
            ->get()
            ->keyBy('id');

        $questionDetails = [];
        foreach ($questionIds as $index => $questionId) {
            $question = $questions->get($questionId);
            if (!$question) continue;

            $studentAnswer = StudentAnswer::where('attempt_id', $attempt->id)
                ->where('question_id', $questionId)
                ->first();

            $selectedOptionId = $studentAnswer?->selected_option_id;
            $isCorrect = $studentAnswer?->is_correct;
            $pointsAwarded = $studentAnswer?->points ?? 0;

            // Get exam question points
            $examQuestion = DB::table('exam_questions')
                ->where('exam_id', $attempt->exam_id)
                ->where('question_id', $questionId)
                ->first();
            $maxPoints = $examQuestion?->points ?? 1;

            // Get options (don't expose is_correct for active exams, but this is already checked above)
            $options = DB::table('question_options')
                ->where('question_id', $questionId)
                ->orderBy('id')
                ->get()
                ->map(function ($opt) use ($selectedOptionId) {
                    return [
                        'id' => $opt->id,
                        'option_text' => $opt->option_text,
                        'is_selected' => $opt->id == $selectedOptionId,
                        'is_correct' => $opt->is_correct, // Exposed only for completed attempts
                    ];
                })->toArray();

            // Determine answer status
            $answerStatus = 'unanswered';
            if ($studentAnswer) {
                if ($isCorrect === true) {
                    $answerStatus = 'correct';
                } elseif ($isCorrect === false) {
                    $answerStatus = 'incorrect';
                }
            }

            $questionDetails[] = [
                'question_number' => $index + 1,
                'question_id' => $questionId,
                'question_text' => $question->question_text,
                'question_type' => $question->question_type,
                'options' => $options,
                'selected_answer' => $selectedOptionId,
                'correct_answer' => DB::table('question_options')
                    ->where('question_id', $questionId)
                    ->where('is_correct', true)
                    ->value('id'),
                'answer_status' => $answerStatus,
                'points_awarded' => $pointsAwarded,
                'max_points' => $maxPoints,
                'explanation' => $question->explanation,
                'topic' => $question->topic_id ? DB::table('topics')->where('id', $question->topic_id)->value('topic_name') : null,
            ];
        }

        return [
            // Exam information
            'exam_title' => $attempt->exam->exam_title,
            'exam_category' => $attempt->exam->category->category_name ?? 'Real Exam',
            'department' => $attempt->exam->department->name ?? null,
            'university' => $attempt->exam->department->college->name ?? null,
            'exam_date' => $attempt->start_time?->toIso8601String(),
            'start_time' => $attempt->start_time?->toIso8601String(),
            'end_time' => $attempt->end_time?->toIso8601String() ?? $attempt->completed_at?->toIso8601String(),
            'duration' => $duration,
            'allowed_duration' => $attempt->exam->total_time ?? null,
            'status' => $attempt->attempt_status,
            'pass_mark' => $passMark,
            'score' => $score,
            'maximum_marks' => $maxMarks,
            'percentage' => $percentage,
            'passed' => $passed,
            'time_expired' => $attempt->time_expired,

            // Performance summary
            'total_questions' => $totalQuestions,
            'answered' => $answered,
            'correct' => $correct,
            'incorrect' => $incorrect,
            'unanswered' => $unanswered,
            'marks_obtained' => $score,
            'marks_lost' => $maxMarks - $score,

            // Question-by-question review
            'questions' => $questionDetails,
        ];
    }
}
