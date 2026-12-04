<?php

namespace App\Events;

use App\Models\Question;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * Fired when a question becomes officially published for the first time
 * (questions.approved transitions to true, or a question is created with
 * approved = true).
 *
 * Ordinary edits, reordering, metadata or blueprint changes do NOT fire this
 * event — only the first publication counts (per the notification design).
 */
class QuestionPublished
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public function __construct(public readonly Question $question)
    {
    }
}
