<?php

namespace App\Http\Controllers;

use App\Models\Exam;
use App\Models\ExamAttempt;
use App\Models\ExamStudent;
use App\Models\StudentAnswer;
use App\Models\TeacherStudent;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class TeacherResultsController extends Controller
{
    /**
     * Get overall results for an exam (all student attempts).
     */
    public function getExamResults(Request $request, $examId)
    {
        $teacher = $request->user();

        $exam = Exam::where('id', $examId)
            ->where('created_by', $teacher->id)
            ->with(['questions'])
            ->firstOrFail();

        $completedQuery = ExamAttempt::where('exam_id', $examId)->where('status', 'completed');

        $attempts = (clone $completedQuery)
            ->with(['student:id,name,email,avatar', 'user:id,name,email,avatar'])
            ->orderBy('score', 'desc')
            ->paginate(10);

        $totalAssigned = ExamStudent::where('exam_id', $examId)
            ->where('is_active', true)
            ->count();

        $totalCompleted = $attempts->total();
        $avgScore = (clone $completedQuery)->avg('score') ?? 0;
        $maxScore = (clone $completedQuery)->max('score') ?? 0;
        $minScore = (clone $completedQuery)->min('score') ?? 0;
        $avgTime = (clone $completedQuery)->avg('time_taken') ?? 0;
        $passMark = (int) ($exam->passing_percentage ?? 50);

        $attempts->getCollection()->transform(function ($attempt, $index) use ($attempts) {
            return [
                'rank' => (($attempts->currentPage() - 1) * $attempts->perPage()) + $index + 1,
                'student_id' => $attempt->user_id,
                'student_name' => $attempt->user->name ?? 'N/A',
                'student_email' => $attempt->user->email ?? 'N/A',
                'avatar' => $attempt->user->avatar,
                'score' => $attempt->score,
                'correct_answers' => $attempt->correct_answers,
                'wrong_answers' => $attempt->wrong_answers,
                'skipped_answers' => $attempt->skipped_answers,
                'total_questions' => $attempt->total_questions,
                'time_taken' => $attempt->time_taken,
                'completed_at' => $attempt->end_time,
            ];
        });

        return response()->json([
            'exam' => [
                'id' => $exam->id,
                'exam_title' => $exam->exam_title,
                'total_time' => $exam->total_time,
                'total_questions' => $exam->questions->count(),
            ],
            'summary' => [
                'total_students_assigned' => $totalAssigned,
                'total_completed' => $totalCompleted,
                'total_pending' => $totalAssigned - $totalCompleted,
                'average_score' => round($avgScore, 2),
                'highest_score' => round($maxScore, 2),
                'lowest_score' => round($minScore, 2),
                'average_time_seconds' => round($avgTime),
                'passing_percentage' => $passMark,
                'pass_rate' => $totalCompleted > 0
                    ? round(((clone $completedQuery)->where('score', '>=', $passMark)->count() / $totalCompleted) * 100, 2)
                    : 0,
            ],
            'results' => $attempts,
        ]);
    }

    /**
     * Get detailed result for a specific student's exam attempt.
     */
    public function getStudentResult(Request $request, $examId, $studentId)
    {
        $teacher = $request->user();

        $exam = Exam::where('id', $examId)
            ->where('created_by', $teacher->id)
            ->firstOrFail();

        $attempt = ExamAttempt::where('exam_id', $examId)
            ->where('user_id', $studentId)
            ->where('status', 'completed')
            ->with(['user:id,name,email'])
            ->latest()
            ->first();

        if (!$attempt) {
            return response()->json(['message' => 'No completed attempt found for this student'], 404);
        }

        $answers = StudentAnswer::where('attempt_id', $attempt->id)
            ->with(['question:id,question_text,question_type', 'selectedOption:id,option_text,is_correct'])
            ->paginate(10);

        $answers->getCollection()->transform(function ($answer) {
            return [
                'question_id' => $answer->question_id,
                'question_text' => $answer->question->question_text ?? 'N/A',
                'question_type' => $answer->question->question_type ?? 'N/A',
                'selected_option' => $answer->selectedOption?->option_text ?? $answer->selected_option,
                'is_correct' => $answer->is_correct,
                'points' => $answer->points,
                'time_taken_seconds' => $answer->time_taken_seconds,
            ];
        });

        return response()->json([
            'exam' => $exam->only(['id', 'exam_title', 'total_time']),
            'student' => $attempt->user->only(['id', 'name', 'email']),
            'attempt' => [
                'id' => $attempt->id,
                'score' => $attempt->score,
                'correct_answers' => $attempt->correct_answers,
                'wrong_answers' => $attempt->wrong_answers,
                'skipped_answers' => $attempt->skipped_answers,
                'total_questions' => $attempt->total_questions,
                'time_taken' => $attempt->time_taken,
                'start_time' => $attempt->start_time,
                'end_time' => $attempt->end_time,
            ],
            'answers' => $answers,
        ]);
    }

    /**
     * Get all results for a specific student across teacher's exams.
     */
    public function getStudentAllResults(Request $request, $studentId)
    {
        $teacher = $request->user();

        // Verify student belongs to this teacher
        $isTeacherStudent = TeacherStudent::where('teacher_id', $teacher->id)
            ->where('student_id', $studentId)
            ->exists();

        if (!$isTeacherStudent) {
            return response()->json(['message' => 'Student not in your list'], 404);
        }

        $examIds = Exam::where('created_by', $teacher->id)->pluck('id');

        $attempts = ExamAttempt::where('user_id', $studentId)
            ->whereIn('exam_id', $examIds)
            ->where('status', 'completed')
            ->with(['exam:id,exam_title,total_time'])
            ->orderBy('created_at', 'desc')
            ->paginate(10);

        $totalExams = ExamStudent::where('student_id', $studentId)
            ->whereIn('exam_id', $examIds)
            ->where('is_active', true)
            ->count();

        $attempts->getCollection()->transform(function ($attempt) {
            return [
                'exam_id' => $attempt->exam_id,
                'exam_title' => $attempt->exam->exam_title ?? 'N/A',
                'score' => $attempt->score,
                'correct_answers' => $attempt->correct_answers,
                'wrong_answers' => $attempt->wrong_answers,
                'total_questions' => $attempt->total_questions,
                'time_taken' => $attempt->time_taken,
                'completed_at' => $attempt->end_time,
            ];
        });

        return response()->json([
            'student_id' => $studentId,
            'total_exams_assigned' => $totalExams,
            'total_completed' => $attempts->total(),
            'average_score' => round(ExamAttempt::where('user_id', $studentId)->whereIn('exam_id', $examIds)->where('status', 'completed')->avg('score') ?? 0, 2),
            'results' => $attempts,
        ]);
    }

    /**
     * Get students who haven't completed an exam yet.
     */
    public function getPendingStudents(Request $request, $examId)
    {
        $teacher = $request->user();

        $exam = Exam::where('id', $examId)
            ->where('created_by', $teacher->id)
            ->firstOrFail();

        $assignedStudentIds = ExamStudent::where('exam_id', $examId)
            ->where('is_active', true)
            ->pluck('student_id');

        $completedStudentIds = ExamAttempt::where('exam_id', $examId)
            ->where('status', 'completed')
            ->pluck('user_id');

        $pendingStudentIds = $assignedStudentIds->diff($completedStudentIds);

        $pendingStudents = \App\Models\User::whereIn('id', $pendingStudentIds)
            ->select('id', 'name', 'email', 'avatar')
            ->paginate(10); // eager:ok

        return response()->json([
            'exam' => $exam->only(['id', 'exam_title']),
            'total_assigned' => $assignedStudentIds->count(),
            'total_completed' => $completedStudentIds->count(),
            'total_pending' => $pendingStudents->total(),
            'pending_students' => $pendingStudents,
        ]);
    }

    /**
     * Get dashboard overview for teacher.
     */
    public function dashboard(Request $request)
    {
        $teacher = $request->user();

        $totalExams = Exam::where('created_by', $teacher->id)->count();
        $activeExams = Exam::where('created_by', $teacher->id)->where('is_active', true)->count();
        $totalStudents = TeacherStudent::where('teacher_id', $teacher->id)->count();

        $examIds = Exam::where('created_by', $teacher->id)->pluck('id');

        $totalAttempts = ExamAttempt::whereIn('exam_id', $examIds)
            ->where('status', 'completed')
            ->count();

        $avgScore = ExamAttempt::whereIn('exam_id', $examIds)
            ->where('status', 'completed')
            ->avg('score') ?? 0;

        return response()->json([
            'total_exams' => $totalExams,
            'active_exams' => $activeExams,
            'total_students' => $totalStudents,
            'total_completed_attempts' => $totalAttempts,
            'average_score' => round($avgScore, 2),
        ]);
    }
}
