<?php

namespace App\Services;

use App\Models\StudentLearningProfile;
use App\Models\StudentTopicPerformance;
use App\Models\StudyQuiz;
use App\Models\StudyQuizAnswer;
use App\Models\StudySession;
use App\Models\StudyPlan;
use App\Models\Course;
use App\Models\Topic;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class LearningProfileService
{
    protected MasteryEngineService $masteryService;

    public function __construct(MasteryEngineService $masteryService)
    {
        $this->masteryService = $masteryService;
    }

    /**
     * Build or refresh the full learning profile for a student.
     * This creates a per-course snapshot of the student's knowledge.
     */
    public function buildProfile(int $studentId): array
    {
        $courses = $this->getCoursesWithActivity($studentId);
        $profiles = [];

        foreach ($courses as $course) {
            $profile = $this->buildCourseProfile($studentId, $course->id, $course->name);
            $profiles[] = $profile;
        }

        return [
            'student_id' => $studentId,
            'total_subjects' => count($profiles),
            'overall_average' => collect($profiles)->avg('mastery_percentage'),
            'profiles' => $profiles,
            'generated_at' => now()->toDateTimeString(),
        ];
    }

    /**
     * Get the cached learning profile for a student.
     */
    public function getProfile(int $studentId): array
    {
        $profiles = StudentLearningProfile::where('student_id', $studentId)
            ->with('course:id,name')
            ->get();

        return [
            'student_id' => $studentId,
            'total_subjects' => $profiles->count(),
            'overall_average' => $profiles->avg('mastery_percentage'),
            'profiles' => $profiles,
        ];
    }

    /**
     * Get the knowledge map: subject → mastery % for use by the planner.
     */
    public function getKnowledgeMap(int $studentId): array
    {
        $profiles = StudentLearningProfile::where('student_id', $studentId)
            ->get()
            ->keyBy('course_id');

        $courses = Course::whereIn('id', $profiles->keys()->filter()->toArray())->get()->keyBy('id');

        $map = [];
        foreach ($profiles as $courseId => $profile) {
            $courseName = $courses[$courseId]->name ?? $profile->subject_name;
            $map[] = [
                'course_id' => $courseId,
                'subject' => $courseName,
                'mastery' => (float) $profile->mastery_percentage,
                'proficiency' => $profile->proficiency_level,
                'confidence' => (float) $profile->confidence_score,
                'needs_focus' => (float) $profile->mastery_percentage < 50,
            ];
        }

        usort($map, fn($a, $b) => $a['mastery'] <=> $b['mastery']);

        return $map;
    }

    /**
     * Get recommended study priorities based on the knowledge map.
     * Used by the planner to decide what to study next.
     */
    public function getStudyPriorities(int $studentId): array
    {
        $knowledgeMap = $this->getKnowledgeMap($studentId);

        $priorities = [];
        foreach ($knowledgeMap as $subject) {
            if ($subject['needs_focus']) {
                $priorities[] = [
                    'course_id' => $subject['course_id'],
                    'subject' => $subject['subject'],
                    'reason' => $subject['mastery'] < 30 ? 'critical_weakness' : 'needs_improvement',
                    'priority_score' => round(100 - $subject['mastery'], 2),
                    'suggested_action' => $subject['mastery'] < 30
                        ? 'Start with foundational materials and basic quizzes'
                        : 'Practice more questions and review weak subtopics',
                ];
            }
        }

        usort($priorities, fn($a, $b) => $b['priority_score'] <=> $a['priority_score']);

        return [
            'student_id' => $studentId,
            'needs_attention' => count($priorities) > 0,
            'priorities' => $priorities,
            'strong_subjects' => collect($knowledgeMap)->where('mastery', '>=', 75)->values(),
        ];
    }

    /**
     * Build a profile for a specific course.
     */
    private function buildCourseProfile(int $studentId, int $courseId, string $courseName): array
    {
        $topicStats = $this->getTopicStatsForCourse($studentId, $courseId);
        $quizStats = $this->getQuizStatsForCourse($studentId, $courseId);
        $studyTime = $this->getStudyTimeForCourse($studentId, $courseId);

        $totalAttempted = $topicStats->sum('total_questions');
        $totalCorrect = $topicStats->sum('correct_answers');
        $mastery = $totalAttempted > 0 ? round(($totalCorrect / $totalAttempted) * 100, 2) : 0;

        $confidence = $this->calculateConfidence($totalAttempted, $quizStats['quizzes_taken'], $studyTime['total_minutes']);

        $weakSubtopics = $topicStats->filter(fn($t) => $t['mastery'] < 50)
            ->map(fn($t) => ['topic_id' => $t['topic_id'], 'name' => $t['topic_name'], 'mastery' => $t['mastery']])
            ->values()->toArray();

        $strongSubtopics = $topicStats->filter(fn($t) => $t['mastery'] >= 75)
            ->map(fn($t) => ['topic_id' => $t['topic_id'], 'name' => $t['topic_name'], 'mastery' => $t['mastery']])
            ->values()->toArray();

        $learningPatterns = $this->analyzeLearningPatterns($studentId, $courseId);

        $proficiencyLevel = StudentLearningProfile::getProficiencyLevel($mastery);

        $profile = StudentLearningProfile::updateOrCreate(
            ['student_id' => $studentId, 'course_id' => $courseId],
            [
                'subject_name' => $courseName,
                'mastery_percentage' => $mastery,
                'confidence_score' => $confidence,
                'total_questions_attempted' => $totalAttempted,
                'total_correct' => $totalCorrect,
                'total_study_time_minutes' => $studyTime['total_minutes'],
                'total_quizzes_taken' => $quizStats['quizzes_taken'],
                'average_quiz_score' => $quizStats['average_score'],
                'average_difficulty_handled' => $quizStats['avg_difficulty'],
                'weak_subtopics' => $weakSubtopics,
                'strong_subtopics' => $strongSubtopics,
                'learning_patterns' => $learningPatterns,
                'proficiency_level' => $proficiencyLevel,
                'last_activity_at' => $studyTime['last_activity'],
                'snapshot_at' => now(),
            ]
        );

        return $profile->toArray();
    }

    /**
     * Get topic-level stats for a course.
     */
    private function getTopicStatsForCourse(int $studentId, int $courseId): \Illuminate\Support\Collection
    {
        return StudentTopicPerformance::where('student_id', $studentId)
            ->whereHas('topic', fn($q) => $q->where('course_id', $courseId))
            ->with('topic:id,topic_name,course_id')
            ->get()
            ->map(fn($tp) => [
                'topic_id' => $tp->topic_id,
                'topic_name' => $tp->topic?->topic_name ?? "Topic #{$tp->topic_id}",
                'total_questions' => $tp->total_questions,
                'correct_answers' => $tp->correct_answers,
                'wrong_answers' => $tp->wrong_answers,
                'mastery' => $tp->total_questions > 0
                    ? round(($tp->correct_answers / $tp->total_questions) * 100, 2)
                    : 0,
            ]);
    }

    /**
     * Get quiz stats for a course.
     */
    private function getQuizStatsForCourse(int $studentId, int $courseId): array
    {
        $quizzes = StudyQuiz::where('student_id', $studentId)
            ->where('status', 'completed')
            ->whereHas('task.target', fn($q) => $q->where('course_id', $courseId))
            ->get();

        $quizzesTaken = $quizzes->count();
        $averageScore = $quizzesTaken > 0
            ? round($quizzes->avg(fn($q) => $q->size > 0 ? ($q->score / $q->size) * 100 : 0), 2)
            : 0;

        return [
            'quizzes_taken' => $quizzesTaken,
            'average_score' => $averageScore,
            'avg_difficulty' => 1.0,
        ];
    }

    /**
     * Get study time for a course.
     */
    private function getStudyTimeForCourse(int $studentId, int $courseId): array
    {
        $sessions = StudySession::where('user_id', $studentId)
            ->whereNotNull('ended_at')
            ->whereHas('task.target', fn($q) => $q->where('course_id', $courseId))
            ->get();

        $totalMinutes = round($sessions->sum('duration_seconds') / 60);
        $lastActivity = $sessions->max('started_at');

        return [
            'total_minutes' => $totalMinutes,
            'total_hours' => round($totalMinutes / 60, 2),
            'last_activity' => $lastActivity,
            'session_count' => $sessions->count(),
        ];
    }

    /**
     * Calculate confidence score based on data volume.
     */
    private function calculateConfidence(int $questionsAnswered, int $quizzesTaken, int $studyMinutes): float
    {
        $questionScore = min($questionsAnswered / 100, 1) * 40;
        $quizScore = min($quizzesTaken / 10, 1) * 35;
        $timeScore = min($studyMinutes / 600, 1) * 25;

        return round($questionScore + $quizScore + $timeScore, 2);
    }

    /**
     * Analyze learning patterns for a course.
     */
    private function analyzeLearningPatterns(int $studentId, int $courseId): array
    {
        $sessions = StudySession::where('user_id', $studentId)
            ->whereNotNull('ended_at')
            ->whereHas('task.target', fn($q) => $q->where('course_id', $courseId))
            ->get();

        if ($sessions->isEmpty()) {
            return ['pattern' => 'insufficient_data'];
        }

        $sessionTypes = $sessions->groupBy('session_type')->map->count()->toArray();
        $avgDuration = $sessions->avg('duration_seconds');
        $preferredTime = $sessions->groupBy(fn($s) => $s->started_at->hour >= 6 && $s->started_at->hour < 12
            ? 'morning' : ($s->started_at->hour >= 12 && $s->started_at->hour < 18 ? 'afternoon' : 'evening'))
            ->map->count()
            ->sortDesc()
            ->keys()
            ->first();

        return [
            'preferred_time' => $preferredTime,
            'average_session_minutes' => round($avgDuration / 60),
            'preferred_session_type' => collect($sessionTypes)->sortDesc()->keys()->first(),
            'session_type_distribution' => $sessionTypes,
            'total_sessions' => $sessions->count(),
        ];
    }

    /**
     * Get all courses the student has activity in.
     */
    private function getCoursesWithActivity(int $studentId): \Illuminate\Support\Collection
    {
        $courseIds = collect();

        $courseIds = $courseIds->merge(
            StudentTopicPerformance::where('student_id', $studentId)
                ->whereHas('topic', fn($q) => $q->whereNotNull('course_id'))
                ->with('topic:id,course_id')
                ->get()
                ->pluck('topic.course_id')
                ->filter()
        );

        $courseIds = $courseIds->merge(
            StudyQuizAnswer::whereHas('quiz', fn($q) => $q->where('student_id', $studentId))
                ->whereHas('question', fn($q) => $q->whereNotNull('course_id'))
                ->with('question:id,course_id')
                ->get()
                ->pluck('question.course_id')
                ->filter()
        );

        $courseIds = $courseIds->unique();

        return Course::whereIn('id', $courseIds)->get();
    }
}
