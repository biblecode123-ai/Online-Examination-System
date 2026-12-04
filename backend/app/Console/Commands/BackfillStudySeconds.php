<?php

namespace App\Console\Commands;

use App\Models\ReadingSession;
use App\Models\UserDailyAnalytics;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Carbon\Carbon;

class BackfillStudySeconds extends Command
{
    protected $signature = 'backfill:study-seconds {--dry-run : Preview without writing}';
    protected $description = 'Backfill study_seconds from user_activity_logs short_note_view records into reading_sessions and user_daily_analytics';

    public function handle(): int
    {
        $dryRun = $this->option('dry-run');

        $this->info('=== Backfill Study Seconds from Activity Logs ===');
        $this->info('Mode: ' . ($dryRun ? 'DRY RUN (no writes)' : 'LIVE'));
        $this->newLine();

        // Step 1: Count source records
        $totalLogs = DB::table('user_activity_logs')
            ->where('activity_type', 'short_note_view')
            ->count();

        $this->info("Source: {$totalLogs} short_note_view records in user_activity_logs");

        if ($totalLogs === 0) {
            $this->info('Nothing to backfill.');
            return self::SUCCESS;
        }

        // Step 2: Read all short_note_view logs, ordered by user + note + time
        $logs = DB::table('user_activity_logs')
            ->where('activity_type', 'short_note_view')
            ->orderBy('user_id')
            ->orderBy('reference_id')
            ->orderBy('created_at')
            ->get();

        $this->info("Read {$logs->count()} records");
        $this->newLine();

        // Step 3: Group into sessions (consecutive views within 5 min = one session)
        $sessions = [];
        $currentSession = null;

        foreach ($logs as $log) {
            $key = "{$log->user_id}_{$log->reference_id}";

            if ($currentSession && $currentSession['key'] === $key) {
                $timeDiff = Carbon::parse($currentSession['last_view'])->diffInSeconds(Carbon::parse($log->created_at));

                if ($timeDiff <= 300) {
                    $currentSession['last_view'] = $log->created_at;
                    $currentSession['view_count']++;
                    $currentSession['log_ids'][] = $log->id;
                    continue;
                }
            }

            if ($currentSession) {
                $sessions[] = $currentSession;
            }

            $currentSession = [
                'key' => $key,
                'user_id' => $log->user_id,
                'study_material_id' => $log->reference_id,
                'started_at' => $log->created_at,
                'last_view' => $log->created_at,
                'view_count' => 1,
                'log_ids' => [$log->id],
            ];
        }

        if ($currentSession) {
            $sessions[] = $currentSession;
        }

        $this->info("Grouped into " . count($sessions) . " reading sessions");
        $this->newLine();

        // Step 4: Create reading_sessions and calculate active_seconds
        $created = 0;
        $skipped = 0;
        $totalActiveSeconds = 0;
        $bar = $this->output->createProgressBar(count($sessions));
        $bar->start();

        foreach ($sessions as $sess) {
            $userId = $sess['user_id'];
            $materialId = $sess['study_material_id'];
            $startedAt = Carbon::parse($sess['started_at']);
            $endedAt = Carbon::parse($sess['last_view']);

            // Calculate active_seconds: prefer duration_seconds from logs
            $durationFromLogs = DB::table('user_activity_logs')
                ->whereIn('id', $sess['log_ids'])
                ->whereNotNull('duration_seconds')
                ->sum('duration_seconds');

            if ($durationFromLogs > 0) {
                $activeSeconds = (int) $durationFromLogs;
            } else {
                // Estimate: 30 seconds per view (conservative)
                $activeSeconds = $sess['view_count'] * 30;
            }

            // Cap at 2 hours per session (sanity check)
            $activeSeconds = min($activeSeconds, 7200);
            $totalActiveSeconds += $activeSeconds;

            // Idempotent: skip if session already exists for this user+note+date
            $exists = ReadingSession::where('user_id', $userId)
                ->where('study_material_id', $materialId)
                ->whereDate('started_at', $startedAt->toDateString())
                ->exists();

            if ($exists) {
                $skipped++;
                $bar->advance();
                continue;
            }

            if (!$dryRun) {
                ReadingSession::create([
                    'user_id' => $userId,
                    'study_material_id' => $materialId,
                    'status' => 'completed',
                    'started_at' => $startedAt,
                    'last_activity_at' => $endedAt,
                    'ended_at' => $endedAt,
                    'active_seconds' => $activeSeconds,
                    'progress_percent' => 100,
                ]);
            }

            $created++;
            $bar->advance();
        }

        $bar->finish();
        $this->newLine(2);

        $this->info("Reading sessions: {$created} created, {$skipped} skipped (already exist)");
        $this->info("Total active seconds backfilled: {$totalActiveSeconds} (" . round($totalActiveSeconds / 3600, 1) . " hours)");
        $this->newLine();

        // Step 5: Aggregate into user_daily_analytics
        if (!$dryRun && $created > 0) {
            $dailyData = DB::table('reading_sessions')
                ->select(
                    'user_id',
                    DB::raw('DATE(started_at) as date'),
                    DB::raw('SUM(active_seconds) as total_active_seconds'),
                    DB::raw('COUNT(*) as session_count'),
                    DB::raw('SUM(CASE WHEN progress_percent >= 80 THEN 1 ELSE 0 END) as completed_count')
                )
                ->where('status', 'completed')
                ->where('active_seconds', '>', 0)
                ->groupBy('user_id', DB::raw('DATE(started_at)'))
                ->get();

            $updated = 0;
            foreach ($dailyData as $row) {
                $existing = UserDailyAnalytics::where('user_id', $row->user_id)
                    ->whereDate('date', $row->date)
                    ->first();

                if ($existing) {
                    $existing->update([
                        'active_study_seconds' => $row->total_active_seconds,
                        'reading_sessions_count' => $row->session_count,
                        'short_notes_completed' => $row->completed_count,
                    ]);
                } else {
                    UserDailyAnalytics::create([
                        'user_id' => $row->user_id,
                        'date' => $row->date,
                        'active_study_seconds' => $row->total_active_seconds,
                        'reading_sessions_count' => $row->session_count,
                        'short_notes_completed' => $row->completed_count,
                    ]);
                }
                $updated++;
            }

            $this->info("User daily analytics: {$updated} rows updated/created");
        } else {
            $this->info("User daily analytics: skipped (dry run or no sessions created)");
        }

        $this->newLine();
        $this->info('=== Backfill Complete ===');
        $this->info("Mode: " . ($dryRun ? 'DRY RUN' : 'LIVE'));
        $this->info("Source records: {$totalLogs}");
        $this->info("Sessions created: {$created}");
        $this->info("Sessions skipped: {$skipped}");
        $this->info("Total active seconds: {$totalActiveSeconds}");
        $this->info("Total active hours: " . round($totalActiveSeconds / 3600, 1));

        return self::SUCCESS;
    }
}
