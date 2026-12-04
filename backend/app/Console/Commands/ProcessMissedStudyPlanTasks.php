<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;

class ProcessMissedStudyPlanTasks extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'studyplan:missed-tasks';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Process missed study plan tasks and generate notifications';

    /**
     * Execute the console command.
     *
     * @return int
     */
    public function handle(\App\Services\StudyPlan\MissedTaskService $service)
    {
        $this->info('Starting to process missed study plan tasks...');
        $count = $service->processMissedTasks();
        $this->info("Processed missed tasks. Sent {$count} new notifications.");
        
        return Command::SUCCESS;
    }
}
