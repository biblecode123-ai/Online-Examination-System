<?php

namespace App\Listeners;

use App\Events\ExamSubmitted;
use App\Services\QuestionStatisticsService;

class UpdateQuestionStatistics
{
    public function __construct(
        protected QuestionStatisticsService $statsService
    ) {}

    public function handle(ExamSubmitted $event): void
    {
        $this->statsService->processExamSubmission($event->attempt, $event->answers);
    }
}
