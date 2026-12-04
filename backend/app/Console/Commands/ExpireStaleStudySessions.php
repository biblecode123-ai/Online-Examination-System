<?php

namespace App\Console\Commands;

use App\Services\StudySessionTrackingService;
use Illuminate\Console\Command;

class ExpireStaleStudySessions extends Command
{
    protected $signature = 'study-sessions:expire';
    protected $description = 'Mark stale study sessions as expired (no heartbeat for > 2 minutes)';

    public function handle(StudySessionTrackingService $service): int
    {
        $expired = $service->expireStaleSessions();

        if ($expired > 0) {
            $this->info("Expired {$expired} stale study session(s).");
        } else {
            $this->info('No stale sessions found.');
        }

        return Command::SUCCESS;
    }
}
