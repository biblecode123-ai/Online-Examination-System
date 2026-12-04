<?php

namespace App\Http\Resources\V1\Exam;

use Illuminate\Http\Resources\Json\JsonResource;

class ExamAttemptResource extends JsonResource
{
    public function toArray($request)
    {
        return [
            'id' => $this->id,
            'student_id' => $this->student_id,
            'exam_id' => $this->exam_id,
            'start_time' => $this->start_time,
            'end_time' => $this->end_time,
            'score' => $this->score,
            'total_questions' => $this->total_questions,
            'correct_answers' => $this->correct_answers,
            'status' => $this->status,
            'time_taken' => $this->time_taken,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,

            'student' => $this->whenLoaded('student', function () {
                return [
                    'id' => $this->student->id,
                    'name' => $this->student->name,
                    'email' => $this->student->email,
                    'role' => $this->student->role,
                ];
            }),

            'exam_mode' => $this->whenLoaded('examMode', function () {
                return [
                    'id' => $this->examMode->id,
                    'name' => $this->examMode->name,
                ];
            }),

            'exam' => $this->whenLoaded('exam', function () {
                return [
                    'id' => $this->exam->id,
                    'exam_title' => $this->exam->exam_title,
                    'total_time' => $this->exam->total_time,
                ];
            }),

            'exam_category' => $this->whenLoaded('exam.category', function () {
                return [
                    'id' => $this->exam->category->id,
                    'name' => $this->exam->category->name,
                    'description' => $this->exam->category->description,
                ];
            }),

            'student_answers' => $this->whenLoaded('studentAnswers', function () {
                return $this->studentAnswers->map(function ($answer) {
                    return [
                        'id' => $answer->id,
                        'question_id' => $answer->question_id,
                        'selected_option_id' => $answer->selected_option_id,
                        'is_correct' => $answer->is_correct,
                    ];
                });
            }),

            'accuracy_rate' => $this->when($this->total_questions > 0,
                round(($this->correct_answers / max($this->total_questions, 1)) * 100, 2)
            ),
            'is_completed' => $this->status === 'completed',
            'is_ongoing' => in_array($this->status, ['started', 'in_progress']),
            'duration_minutes' => $this->when($this->time_taken,
                round($this->time_taken / 60, 2)
            ),
        ];
    }
}
