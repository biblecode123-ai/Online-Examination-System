<?php

namespace App\Console\Commands;

use App\Support\AcademicYear;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Academic-year sanity report for the exam catalog.
 *
 * Lists every distinct `academic_year` label with per-department counts, the
 * grouping key each label collapses to (what the student-facing year tabs and
 * the CMS filter actually group on), and a suggested canonical label so a
 * backfill plan can be verified BEFORE it is applied. Run it again after the
 * bulk update to confirm each group collapsed to a single label.
 *
 * Usage:
 *   php artisan reports:academic-years                # default connection (dev)
 *   php artisan reports:academic-years --connection=mysql2
 *   php artisan reports:academic-years --json         # machine-readable
 *
 * Read-only: no writes are performed.
 */
class AuditAcademicYears extends Command
{
    protected $signature = 'reports:academic-years
                            {--connection= : Database connection to audit (defaults to the default connection)}
                            {--json : Output raw JSON instead of tables}';

    protected $description = 'Report distinct exam academic_year labels with per-department counts and canonical backfill suggestions';

    public function handle(): int
    {
        $connection = $this->option('connection') ?: config('database.default');
        $db = DB::connection($connection);

        $exams = $db->table('exams')
            ->select('id', 'academic_year', 'department_id')
            ->get();
        $deptNames = $db->table('departments')->pluck('name', 'id');

        if ($exams->isEmpty()) {
            $this->warn("No exams found on connection [{$connection}].");

            return self::SUCCESS;
        }

        // label (trimmed, null/'' -> "(no year)") -> aggregate
        /** @var array<string, array{count:int, key:?string, canonical:string, depts:array<string,int>, exam_ids:array<int,int>}> $byLabel */
        $byLabel = [];
        $unclassified = 0;

        foreach ($exams as $exam) {
            $raw = $exam->academic_year;
            $label = ($raw === null || trim((string) $raw) === '') ? '(no year)' : trim((string) $raw);
            $dept = $deptNames[$exam->department_id] ?? '(unassigned)';

            if ($label === '(no year)') {
                $unclassified++;
            }

            $byLabel[$label] ??= [
                'count' => 0,
                'key' => $label === '(no year)' ? null : AcademicYear::key($label),
                'canonical' => $label === '(no year)' ? '' : AcademicYear::normalize($label),
                'depts' => [],
                'exam_ids' => [],
            ];
            $byLabel[$label]['count']++;
            $byLabel[$label]['depts'][$dept] = ($byLabel[$label]['depts'][$dept] ?? 0) + 1;
            $byLabel[$label]['exam_ids'][] = (int) $exam->id;
        }

        // Canonical suggestion per label: years covered by the CMS picker
        // (2018..2011 E.C.) map onto the picker label; anything else needs a
        // human decision and is flagged.
        $pickerYears = range(2018, 2011);
        foreach ($byLabel as $label => &$info) {
            $info['suggested'] = '';
            if ($label === '(no year)') {
                continue;
            }
            if (preg_match('/^(19|20)\d{2}$/', $info['key'] ?? '') && in_array((int) $info['key'], $pickerYears, true)) {
                $info['suggested'] = $info['key'] . ' E.C.';
            } else {
                $info['suggested'] = '(manual — outside picker range or non-numeric)';
            }
        }
        unset($info);

        ksort($byLabel);

        if ($this->option('json')) {
            $this->line(json_encode([
                'connection' => $connection,
                'total_exams' => $exams->count(),
                'unclassified' => $unclassified,
                'labels' => $byLabel,
            ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));

            return self::SUCCESS;
        }

        $this->info("Academic-year audit — connection [{$connection}]");
        $this->line(sprintf(
            'Total exams: %d | classified: %d | unclassified: %d | distinct labels: %d%s',
            $exams->count(),
            $exams->count() - $unclassified,
            $unclassified,
            count($byLabel) - ($unclassified > 0 ? 1 : 0),
            PHP_EOL
        ));

        // Main table: one row per distinct label.
        $rows = [];
        foreach ($byLabel as $label => $info) {
            $deptSummary = collect($info['depts'])
                ->sortDesc()
                ->map(fn (int $c, string $d) => "{$d} ({$c})")
                ->implode(', ');
            $rows[] = [
                'label' => $label,
                'exams' => $info['count'],
                'group key' => $info['key'] ?? '—',
                'suggested canonical' => $info['suggested'] ?: '—',
                'departments' => $deptSummary,
            ];
        }
        $this->table(['raw label', 'exams', 'group key', 'suggested canonical', 'departments'], $rows);

        // Collapsing check: multiple raw labels sharing one group key would
        // currently split the student-facing year tabs — these are the rows a
        // backfill should unify.
        $byKey = [];
        foreach ($byLabel as $label => $info) {
            if ($info['key'] === null) {
                continue;
            }
            $byKey[$info['key']][] = $label;
        }
        $split = array_filter($byKey, fn (array $labels) => count($labels) > 1);

        if ($split !== []) {
            $this->warn('Labels sharing a group key (variant spellings — a backfill should collapse these):');
            foreach ($split as $key => $labels) {
                $this->line("  key [{$key}]: " . implode(' | ', $labels));
            }
        } else {
            $this->line('No variant-spelling collisions: every classified label has a unique group key.');
        }

        $this->line(PHP_EOL . 'Read-only audit — no data was modified. Re-run after the backfill to verify each group collapsed to one canonical label.');

        return self::SUCCESS;
    }
}
