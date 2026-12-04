<?php

namespace App\Http\Controllers;

use App\Models\Exam;
use App\Models\Question;
use App\Models\QuestionStat;
use App\Models\OptionStatistic;
use App\Models\StudentAnswer;
use Illuminate\Http\Request;

class QuestionStatisticsController extends Controller
{
    public function getQuestionStats(Request $request, $questionId)
    {
        $user = $request->user();

        $question = Question::with(['options', 'topic'])->findOrFail($questionId);

        if ($user->role()?->first()?->slug === 'teacher') {
            $hasAccess = Exam::where('created_by', $user->id)
                ->whereHas('questions', function ($q) use ($questionId) {
                    $q->where('id', $questionId);
                })
                ->exists();

            if (!$hasAccess) {
                return response()->json(['message' => 'Unauthorized access to question statistics'], 403);
            }
        }

        $statistics = QuestionStatistic::where('question_id', $questionId)
            ->with(['exam:id,exam_title'])
            ->get();

        $totalAttempts = $statistics->sum('total_attempts');
        $totalCorrect = $statistics->sum('correct_answers');
        $totalWrong = $statistics->sum('wrong_answers');
        $totalSkipped = $statistics->sum('skipped_answers');
        $uniqueUsers = $statistics->sum('unique_users_count');

        $difficultyIndex = $totalAttempts > 0
            ? round($totalCorrect / $totalAttempts, 4)
            : 0;

        $optionStats = OptionStatistic::where('question_id', $questionId)
            ->with(['option:id,option_text,is_correct'])
            ->get()
            ->map(function ($stat) {
                return [
                    'option_id' => $stat->option_id,
                    'option_text' => $stat->option->option_text,
                    'is_correct' => $stat->option->is_correct,
                    'selected_count' => $stat->selected_count,
                ];
            });

        return response()->json([
            'question' => [
                'id' => $question->id,
                'question_text' => $question->question_text,
                'question_type' => $question->question_type,
                'topic' => $question->topic ? $question->topic->topic_name : null,
                'options' => $question->options->map(function ($opt) {
                    return [
                        'id' => $opt->id,
                        'option_text' => $opt->option_text,
                        'is_correct' => $opt->is_correct,
                    ];
                }),
            ],
            'statistics' => [
                'total_attempts' => $totalAttempts,
                'correct_answers' => $totalCorrect,
                'wrong_answers' => $totalWrong,
                'skipped_answers' => $totalSkipped,
                'unique_users' => $uniqueUsers,
                'difficulty_index' => $difficultyIndex,
                'difficulty_label' => $this->getDifficultyLabel($difficultyIndex),
                'correct_percentage' => $totalAttempts > 0
                    ? round(($totalCorrect / $totalAttempts) * 100, 2)
                    : 0,
            ],
            'per_exam' => $statistics->map(function ($stat) {
                return [
                    'exam_id' => $stat->exam_id,
                    'exam_title' => $stat->exam ? $stat->exam->exam_title : 'N/A',
                    'total_attempts' => $stat->total_attempts,
                    'correct_answers' => $stat->correct_answers,
                    'wrong_answers' => $stat->wrong_answers,
                    'skipped_answers' => $stat->skipped_answers,
                    'difficulty_index' => $stat->difficulty_index,
                    'difficulty_label' => $this->getDifficultyLabel($stat->difficulty_index),
                ];
            }),
            'option_breakdown' => $optionStats,
        ]);
    }

    public function getExamQuestionStats(Request $request, $examId)
    {
        $user = $request->user();

        $exam = Exam::findOrFail($examId);

        if ($user->role()?->first()?->slug === 'teacher' && $exam->created_by !== $user->id) {
            return response()->json(['message' => 'Unauthorized access'], 403);
        }

        $statistics = QuestionStatistic::where('exam_id', $examId)
            ->with(['question:id,question_text,question_type,topic_id', 'question.topic:id,topic_name'])
            ->get();

        $questions = $statistics->map(function ($stat) {
            $difficultyIndex = $stat->total_attempts > 0
                ? round($stat->correct_answers / $stat->total_attempts, 4)
                : 0;

            return [
                'question_id' => $stat->question_id,
                'question_text' => $stat->question ? $stat->question->question_text : 'N/A',
                'question_type' => $stat->question ? $stat->question->question_type : 'N/A',
                'topic' => ($stat->question && $stat->question->topic) ? $stat->question->topic->topic_name : 'N/A',
                'total_attempts' => $stat->total_attempts,
                'correct_answers' => $stat->correct_answers,
                'wrong_answers' => $stat->wrong_answers,
                'skipped_answers' => $stat->skipped_answers,
                'difficulty_index' => $difficultyIndex,
                'difficulty_label' => $this->getDifficultyLabel($difficultyIndex),
                'correct_percentage' => $stat->total_attempts > 0
                    ? round(($stat->correct_answers / $stat->total_attempts) * 100, 2)
                    : 0,
            ];
        });

        $totalQuestions = $questions->count();
        $easyCount = $questions->filter(function ($q) { return $q['difficulty_index'] >= 0.60; })->count();
        $mediumCount = $questions->filter(function ($q) { return $q['difficulty_index'] >= 0.40 && $q['difficulty_index'] < 0.60; })->count();
        $difficultCount = $questions->filter(function ($q) { return $q['difficulty_index'] >= 0.20 && $q['difficulty_index'] < 0.40; })->count();
        $veryDifficultCount = $questions->filter(function ($q) { return $q['difficulty_index'] < 0.20 && $q['total_attempts'] > 0; })->count();

        return response()->json([
            'exam' => $exam->only(['id', 'exam_title', 'total_time']),
            'summary' => [
                'total_questions' => $totalQuestions,
                'easy' => $easyCount,
                'medium' => $mediumCount,
                'difficult' => $difficultCount,
                'very_difficult' => $veryDifficultCount,
                'no_data' => $questions->filter(function ($q) { return $q['total_attempts'] === 0; })->count(),
            ],
            'questions' => $questions,
        ]);
    }

    public function getDifficultyOverview(Request $request)
    {
        $teacher = $request->user();

        $examIds = Exam::where('created_by', $teacher->id)->pluck('id');

        $statistics = QuestionStatistic::whereIn('exam_id', $examIds)
            ->with(['question:id,question_text,question_type'])
            ->get();

        $questionStats = $statistics->groupBy('question_id')->map(function ($stats, $questionId) {
            $totalAttempts = $stats->sum('total_attempts');
            $totalCorrect = $stats->sum('correct_answers');
            $difficultyIndex = $totalAttempts > 0 ? round($totalCorrect / $totalAttempts, 4) : 0;

            return [
                'question_id' => $questionId,
                'question_text' => $stats->first()->question ? $stats->first()->question->question_text : 'N/A',
                'total_attempts' => $totalAttempts,
                'correct_answers' => $totalCorrect,
                'difficulty_index' => $difficultyIndex,
                'difficulty_label' => $this->getDifficultyLabel($difficultyIndex),
            ];
        })->values();

        return response()->json([
            'total_questions' => $questionStats->count(),
            'easy' => $questionStats->filter(function ($q) { return $q['difficulty_index'] >= 0.60; })->values(),
            'medium' => $questionStats->filter(function ($q) { return $q['difficulty_index'] >= 0.40 && $q['difficulty_index'] < 0.60; })->values(),
            'difficult' => $questionStats->filter(function ($q) { return $q['difficulty_index'] >= 0.20 && $q['difficulty_index'] < 0.40; })->values(),
            'very_difficult' => $questionStats->filter(function ($q) { return $q['difficulty_index'] < 0.20 && $q['total_attempts'] > 0; })->values(),
        ]);
    }

    public function getQuestionStudentAnswers(Request $request, $examId, $questionId)
    {
        $user = $request->user();

        $exam = Exam::findOrFail($examId);

        if ($user->role()?->first()?->slug === 'teacher' && $exam->created_by !== $user->id) {
            return response()->json(['message' => 'Unauthorized access'], 403);
        }

        $answers = StudentAnswer::where('question_id', $questionId)
            ->whereHas('attempt', function ($q) use ($examId) {
                $q->where('exam_id', $examId);
            })
            ->with(['attempt:id,user_id', 'attempt.user:id,name,email', 'selectedOption:id,option_text'])
            ->get();

        $correct = $answers->where('is_correct', true)->map(function ($a) {
            return [
                'user_id' => $a->attempt->user_id,
                'user_name' => $a->attempt->user ? $a->attempt->user->name : 'N/A',
                'user_email' => $a->attempt->user ? $a->attempt->user->email : 'N/A',
                'selected_option' => $a->selectedOption ? $a->selectedOption->option_text : $a->selected_option,
                'answered_at' => $a->answered_at,
            ];
        });

        $wrong = $answers->where('is_correct', false)->map(function ($a) {
            return [
                'user_id' => $a->attempt->user_id,
                'user_name' => $a->attempt->user ? $a->attempt->user->name : 'N/A',
                'user_email' => $a->attempt->user ? $a->attempt->user->email : 'N/A',
                'selected_option' => $a->selectedOption ? $a->selectedOption->option_text : $a->selected_option,
                'answered_at' => $a->answered_at,
            ];
        });

        return response()->json([
            'question_id' => $questionId,
            'exam_id' => $examId,
            'total_answers' => $answers->count(),
            'correct_count' => $correct->count(),
            'wrong_count' => $wrong->count(),
            'correct_students' => $correct->values(),
            'wrong_students' => $wrong->values(),
        ]);
    }

    private function getDifficultyLabel(float $index): string
    {
        if ($index >= 0.80) return 'very easy';
        if ($index >= 0.60) return 'easy';
        if ($index >= 0.40) return 'medium';
        if ($index >= 0.20) return 'difficult';
        return 'very difficult';
    }
}
