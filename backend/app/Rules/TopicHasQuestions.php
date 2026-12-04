<?php

namespace App\Rules;

use App\Models\Topic;
use App\Models\Question;
use Illuminate\Contracts\Validation\Rule;

class TopicHasQuestions implements Rule
{
    /**
     * Determine if the validation rule passes.
     * Validates that a topic has at least one associated question.
     *
     * @param  string  $attribute
     * @param  mixed  $value  The topic_id to validate
     * @return bool
     */
    public function passes($attribute, $value): bool
    {
        // Check if topic exists
        $topic = Topic::find($value);
        
        if (!$topic) {
            return false;
        }

        // Check if topic has at least one question
        return Question::where('topic_id', $value)->exists();
    }

    /**
     * Get the validation error message.
     *
     * @return string
     */
    public function message(): string
    {
        return 'The selected topic must have at least one question associated with it.';
    }
}
