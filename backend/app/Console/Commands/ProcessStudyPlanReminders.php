<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;

class ProcessStudyPlanReminders extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'studyplan:reminders';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Process and generate study plan reminders';

    /**
     * Execute the console command.
     *
     * @return int
     */
    public function handle(\App\Services\StudyPlan\TaskReminderService $service)
    {
        $this->info('Starting to process study plan reminders...');
        $count = $service->processReminders();
        $this->info("Processed reminders. Sent {$count} new notifications.");
        
        return Command::SUCCESS;
    }
}
