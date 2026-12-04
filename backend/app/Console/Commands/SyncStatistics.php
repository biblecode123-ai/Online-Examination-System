<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;

class SyncStatistics extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'app:sync-statistics';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Synchronize question and option statistics from historical student answer data';

    /**
     * Execute the console command.
     *
     * @return int
     */
    public function handle()
    {
        $this->info('Starting statistics synchronization...');

        // Clear existing statistics
        \App\Models\QuestionStatistic::truncate();
        \App\Models\OptionStatistic::truncate();

        $this->info('Truncated existing statistics tables.');

        // Get all completed attempts for existing users
        $attempts = \App\Models\ExamAttempt::where('status', 'completed')
            ->whereHas('student') // Ensure user exists
            ->with(['studentAnswers'])
            ->get();

        $bar = $this->output->createProgressBar($attempts->count());
        $bar->start();

        foreach ($attempts as $attempt) {
            foreach ($attempt->studentAnswers as $answer) {
                // Update Option Statistic for matching options
                if ($answer->selected_option_id) {
                    \App\Models\OptionStatistic::updateOrCreate(
                        [
                            'question_id' => $answer->question_id,
                            'option_id' => $answer->selected_option_id,
                        ],
                        [
                            'selected_count' => \DB::raw('selected_count + 1'),
                        ]
                    );
                }

                // Update Question Statistic
                $qStat = \App\Models\QuestionStatistic::firstOrNew([
                    'exam_id' => $attempt->exam_id,
                    'question_id' => $answer->question_id,
                ]);

                $isSkipped = empty($answer->selected_option_id) && empty($answer->answer_text);

                $qStat->total_attempts += 1;
                if ($isSkipped) {
                    $qStat->skipped_answers += 1;
                } elseif ($answer->is_correct) {
                    $qStat->correct_answers += 1;
                } else {
                    $qStat->wrong_answers += 1;
                }

                // difficulty_index
                if ($qStat->total_attempts > 0) {
                    $qStat->difficulty_index = $qStat->correct_answers / $qStat->total_attempts;
                }

                $qStat->save();
            }
            $bar->advance();
        }

        $bar->finish();
        $this->newLine();
        $this->info('Phase 1: Basic counts completed.');

        // Phase 2: Calculate Unique Users Count
        $this->info('Phase 2: Calculating unique users counts...');
        $qStats = \App\Models\QuestionStatistic::all();
        $bar = $this->output->createProgressBar($qStats->count());
        $bar->start();

        foreach ($qStats as $stat) {
            $uniqueUsersCount = \App\Models\StudentAnswer::where('question_id', $stat->question_id)
                ->whereHas('attempt', function($query) use ($stat) {
                    $query->where('exam_id', $stat->exam_id)
                          ->where('status', 'completed');
                })
                ->join('exam_attempts', 'student_answers.attempt_id', '=', 'exam_attempts.id')
                ->distinct('exam_attempts.student_id')
                ->count();

            $stat->unique_users_count = $uniqueUsersCount;
            $stat->save();
            $bar->advance();
        }

        $bar->finish();
        $this->newLine();
        $this->info('Statistics synchronization completed successfully!');

        return Command::SUCCESS;
    }
}
