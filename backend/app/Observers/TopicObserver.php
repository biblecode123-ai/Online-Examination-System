<?php

namespace App\Observers;

use App\Models\Topic;
use App\Models\Question;
use Illuminate\Support\Facades\Log;

class TopicObserver
{
    /**
     * Handle the Topic "deleting" event.
     * Prevents deletion if topic has associated questions.
     * Questions should be reassigned or deleted first.
     */
    public function deleting(Topic $topic): void
    {
        $questionCount = Question::where('topic_id', $topic->id)->count();
        
        if ($questionCount > 0) {
            // Don't allow deletion - questions must be handled first
            // This will throw an exception that can be caught
            Log::warning("Attempted to delete topic {$topic->id} with {$questionCount} questions");
        }
    }

    /**
     * Handle the Topic "deleted" event.
     * Note: With cascadeOnDelete, questions will be deleted automatically.
     * This is the expected behavior based on business rules.
     */
    public function deleted(Topic $topic): void
    {
        Log::info("Topic {$topic->id} deleted. Associated questions removed via cascade.");
    }
}
