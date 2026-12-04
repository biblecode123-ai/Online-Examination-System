<?php

namespace App\Http\Resources;

use Illuminate\Http\Resources\Json\JsonResource;

class ExamAttemptResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return array|\Illuminate\Contracts\Support\Arrayable|\JsonSerializable
     */
    public function toArray($request)
    {
        return [
            'id' => $this->id,
            'student_id' => $this->student_id,
            'exam_id' => $this->exam_id,
            'start_time' => $this->start_time,
            'expires_at' => $this->expires_at,
            'end_time' => $this->end_time,
            'score' => $this->score,
            'total_questions' => $this->total_questions,
            'correct_answers' => $this->correct_answers,
            'status' => $this->status,
            'time_taken' => $this->time_taken,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
            
            // Include relationships when loaded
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
                    'passing_percentage' => $this->pass_mark ?? $this->exam->passing_percentage ?? 50,
                    'pass_mark' => $this->pass_mark ?? $this->exam->passing_percentage ?? 50,
                ];
            }),

            // Result flags (only meaningful for completed attempts; derived
            // server-side from the authoritative score + pass mark)
            'wrong_answers' => $this->when($this->wrong_answers !== null, fn () => (int) $this->wrong_answers),
            'skipped_answers' => $this->when($this->skipped_answers !== null, fn () => (int) $this->skipped_answers),
            'passed' => $this->when($this->status === 'completed', function () {
                return $this->getEffectivePassed();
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
            
            // Computed properties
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
