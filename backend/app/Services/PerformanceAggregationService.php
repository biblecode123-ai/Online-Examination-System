<?php

namespace App\Services;

use App\Models\StudyQuiz;
use App\Models\StudentTopicPerformance;

class PerformanceAggregationService
{
    /**
     * Update student_topic_performance table dynamically from a completed StudyQuiz.
     */
    public function updateFromQuiz(StudyQuiz $quiz)
    {
        if ($quiz->status !== 'completed' || !$quiz->answers) {
            return;
        }

        // We load the questions for the answers to get their topic_ids
        $quiz->loadMissing('answers.question');

        // Group the answers by topic_id
        $topicStats = [];
        
        foreach ($quiz->answers as $answer) {
            $question = $answer->question;
            if (!$question || !$question->topic_id) {
                continue;
            }

            $topicId = $question->topic_id;
            if (!isset($topicStats[$topicId])) {
                $topicStats[$topicId] = [
                    'total' => 0,
                    'correct' => 0,
                    'wrong' => 0,
                ];
            }

            $topicStats[$topicId]['total']++;
            if ($answer->is_correct) {
                $topicStats[$topicId]['correct']++;
            } else {
                $topicStats[$topicId]['wrong']++;
            }
        }

        // Now, update or create the performance records for each topic
        foreach ($topicStats as $topicId => $stats) {
            $performance = StudentTopicPerformance::firstOrNew([
                'student_id' => $quiz->student_id,
                'topic_id' => $topicId,
            ]);

            $performance->total_questions = ($performance->total_questions ?? 0) + $stats['total'];
            $performance->correct_answers = ($performance->correct_answers ?? 0) + $stats['correct'];
            $performance->wrong_answers = ($performance->wrong_answers ?? 0) + $stats['wrong'];

            // Recalculate mastery_score
            if ($performance->total_questions > 0) {
                $performance->mastery_score = round(($performance->correct_answers / $performance->total_questions) * 100, 2);
            } else {
                $performance->mastery_score = 0;
            }

            $performance->save();
        }
    }
}
