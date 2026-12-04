<?php

namespace App\Listeners;

use App\Events\QuestionPublished;
use App\Services\Telegram\NewQuestionNotificationService;
use Illuminate\Contracts\Queue\ShouldQueue;

/**
 * Queued listener: keeps question-save requests fast by doing recipient
 * resolution and job dispatching off the request cycle.
 */
class NotifyStudentsOfNewQuestion implements ShouldQueue
{
    public function __construct(protected NewQuestionNotificationService $service)
    {
    }

    public function handle(QuestionPublished $event): void
    {
        $this->service->handlePublishedQuestion($event->question);
    }
}
