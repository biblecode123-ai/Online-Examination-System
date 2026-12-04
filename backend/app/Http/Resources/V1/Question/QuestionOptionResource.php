<?php

namespace App\Http\Resources\V1\Question;

use Illuminate\Http\Resources\Json\JsonResource;

class QuestionOptionResource extends JsonResource
{
    public function toArray($request)
    {
        return [
            'id' => $this->id,
            'option_text' => $this->option_text,
            'is_correct' => $this->is_correct,
            'question_id' => $this->question_id,
            'option_image' => $this->option_image,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,

            'question' => $this->whenLoaded('question', function () {
                return [
                    'id' => $this->question->id,
                    'question_text' => $this->question->question_text,
                    'question_type' => $this->question->question_type,
                    'topic_id' => $this->question->topic_id,
                    'approved' => $this->question->approved,
                ];
            }),

            'is_correct_option' => $this->is_correct,
            'has_image' => !empty($this->option_image),
            'option_position' => $this->getOptionPosition(),
            'option_label' => $this->getOptionLabel(),
            'correctness_badge' => $this->getCorrectnessBadge(),
        ];
    }

    private function getOptionPosition()
    {
        if (!$this->question_id) {
            return 0;
        }

        $position = \App\Models\QuestionOption::where('question_id', $this->question_id)
            ->where('id', '<=', $this->id)
            ->count();

        return $position;
    }

    private function getOptionLabel()
    {
        $position = $this->getOptionPosition();
        $labels = ['A', 'B', 'C', 'D', 'E', 'F', 'G', 'H', 'I', 'J', 'K', 'L', 'M', 'N', 'O', 'P', 'Q', 'R', 'S', 'T', 'U', 'V', 'W', 'X', 'Y', 'Z'];

        return $labels[$position - 1] ?? $position;
    }

    private function getCorrectnessBadge()
    {
        return [
            'is_correct' => $this->is_correct,
            'label' => $this->is_correct ? 'Correct' : 'Incorrect',
            'color' => $this->is_correct ? 'green' : 'red',
            'icon' => $this->is_correct ? '✓' : '✗',
            'css_class' => $this->is_correct ? 'badge-success' : 'badge-danger',
        ];
    }
}
