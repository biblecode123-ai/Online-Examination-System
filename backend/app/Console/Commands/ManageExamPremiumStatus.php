<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class ManageExamPremiumStatus extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'exam-premium {action : Action to perform (randomize, set-premium, set-free, status)} {--percentage=30 : Percentage of exams to make premium (for randomize)} {--exam-id= : Specific exam ID to set premium/free}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Manage exam premium status for volatile control';

    /**
     * Execute the console command.
     *
     * @return int
     */
    public function handle()
    {
        $action = $this->argument('action');

        switch ($action) {
            case 'randomize':
                return $this->randomizePremiumStatus();
            case 'set-premium':
                return $this->setExamPremium(true);
            case 'set-free':
                return $this->setExamPremium(false);
            case 'status':
                return $this->showStatus();
            default:
                $this->error('Invalid action. Use: randomize, set-premium, set-free, or status');
                return Command::FAILURE;
        }
    }

    private function randomizePremiumStatus()
    {
        $percentage = (int) $this->option('percentage');
        
        if ($percentage < 0 || $percentage > 100) {
            $this->error('Percentage must be between 0 and 100');
            return Command::FAILURE;
        }

        $total = DB::table('exams')->count();
        
        if ($total === 0) {
            $this->warn('No exams found in database');
            return Command::SUCCESS;
        }

        $premiumCount = (int) ceil($total * ($percentage / 100));

        $this->info("Total exams: {$total}");
        $this->info("Setting {$premiumCount} exams as premium ({$percentage}%)");

        // Get random exam IDs to make premium
        $premiumExamIds = DB::table('exams')
            ->inRandomOrder()
            ->limit($premiumCount)
            ->pluck('id')
            ->toArray();

        // Set premium exams
        DB::table('exams')
            ->whereIn('id', $premiumExamIds)
            ->update(['is_premium' => 1]);

        // Set remaining exams as free
        DB::table('exams')
            ->whereNotIn('id', $premiumExamIds)
            ->update(['is_premium' => 0]);

        // Verify the changes
        $actualPremium = DB::table('exams')->where('is_premium', 1)->count();
        $actualFree = DB::table('exams')->where('is_premium', 0)->count();

        $this->info("✅ Premium exams: {$actualPremium}");
        $this->info("✅ Free exams: {$actualFree}");
        $this->info("✅ Exam premium status randomized successfully!");

        return Command::SUCCESS;
    }

    private function setExamPremium($isPremium)
    {
        $examId = $this->option('exam-id');

        if (!$examId) {
            $this->error('Please provide --exam-id option');
            return Command::FAILURE;
        }

        $exam = DB::table('exams')->where('id', $examId)->first();

        if (!$exam) {
            $this->error("Exam with ID {$examId} not found");
            return Command::FAILURE;
        }

        DB::table('exams')
            ->where('id', $examId)
            ->update(['is_premium' => $isPremium ? 1 : 0]);

        $status = $isPremium ? 'premium' : 'free';
        $this->info("✅ Exam {$examId} set to {$status}");

        return Command::SUCCESS;
    }

    private function showStatus()
    {
        $total = DB::table('exams')->count();
        $active = DB::table('exams')->where('is_active', 1)->count();
        $premium = DB::table('exams')->where('is_premium', 1)->count();
        $free = DB::table('exams')->where('is_premium', 0)->count();

        $this->info("=== Exam Status ===");
        $this->info("Total exams: {$total}");
        $this->info("Active exams: {$active}");
        $this->info("Premium exams: {$premium}");
        $this->info("Free exams: {$free}");

        if ($total > 0) {
            $premiumPercentage = round(($premium / $total) * 100, 2);
            $this->info("Premium percentage: {$premiumPercentage}%");
        }

        return Command::SUCCESS;
    }
}
