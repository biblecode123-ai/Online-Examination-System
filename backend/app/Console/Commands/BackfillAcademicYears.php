<?php

namespace App\Console\Commands;

use App\Models\Exam;
use App\Support\AcademicYear;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class BackfillAcademicYears extends Command
{
    protected $signature = 'backfill:academic-years {--force : Actually write updates (default is dry-run)}';
    protected $description = 'Auto-extract academic years from exam titles, normalize, and list remaining manual assignments';

    public function handle(): int
    {
        $force = $this->option('force');

        $this->info('=== Academic Year Backfill ===');
        $this->line('Mode: ' . ($force ? 'WRITE' : 'DRY-RUN (pass --force to commit)'));
        $this->newLine();

        $unlabeled = Exam::whereNull('academic_year')
            ->orWhere('academic_year', '')
            ->orWhereRaw('TRIM(academic_year) = ""')
            ->orderBy('id')
            ->get();

        $this->line("Total unlabeled exams: {$unlabeled->count()}");
        $this->newLine();

        // ── Step 1: Auto-extract from title ──────────────────────────────────
        $titleUpdates = [];

        foreach ($unlabeled as $exam) {
            $title = $exam->exam_title ?? '';
            if (preg_match('/\b(20\d{2}(?:\/(?:20)?\d{2})?)\b/', $title, $m)) {
                $raw = $m[1];
                $canonical = AcademicYear::normalize($raw);
                if ($canonical !== '' && $canonical !== $exam->academic_year) {
                    $titleUpdates[$exam->id] = [
                        'title' => $title,
                        'raw' => $raw,
                        'canonical' => $canonical,
                    ];
                }
            }
        }

        $this->warn("── Step 1: Auto-extract from title ─────────────────────────────────");
        $this->line("Exams with year extractable from title: " . count($titleUpdates));
        $this->newLine();

        if (!empty($titleUpdates)) {
            $this->table(
                ['ID', 'Raw Year', 'Canonical', 'Title'],
                array_map(fn($id, $info) => [
                    $id,
                    $info['raw'],
                    $info['canonical'],
                    substr($info['title'], 0, 55),
                ], array_keys($titleUpdates), $titleUpdates)
            );

            if ($force) {
                $updated = 0;
                foreach ($titleUpdates as $id => $info) {
                    Exam::where('id', $id)->update(['academic_year' => $info['canonical']]);
                    $updated++;
                }
                $this->info("✔ Updated {$updated} exams with canonical year from title.");
            } else {
                $this->warn("[DRY-RUN] Would update " . count($titleUpdates) . " exams. Re-run with --force to commit.");
            }
        }

        $this->newLine();

        // ── Step 2: Group remaining by department ─────────────────────────────
        $stillUnlabeled = $unlabeled->reject(fn($e) => isset($titleUpdates[$e->id]));

        $this->warn("── Step 2: Remaining unlabeled exams (by department) ────────────────");
        $this->line("Exams still needing a year: " . $stillUnlabeled->count());
        $this->newLine();

        if ($stillUnlabeled->isEmpty()) {
            $this->info("✔ All exams now have a canonical year — no manual work needed.");
        } else {
            $byDept = $stillUnlabeled->groupBy(fn($e) => $e->department_id ?? 'unassigned');

            $deptIds = $byDept->keys()->filter(fn($k) => $k !== 'unassigned')->map(fn($k) => (int) $k);
            $deptNames = DB::table('departments')
                ->whereIn('id', $deptIds)
                ->pluck('name', 'id')
                ->toArray();

            $rows = [];
            foreach ($byDept as $deptId => $exams) {
                $name = $deptId === 'unassigned' ? '(no department)' : ($deptNames[$deptId] ?? "Dept #{$deptId}");
                $ids = $exams->pluck('id')->implode(', ');
                $rows[] = [$name, $deptId, $exams->count(), substr($ids, 0, 60)];
            }
            $this->table(['Department', 'Dept ID', 'Count', 'Exam IDs'], $rows);

            // Print up to 5 titles per department
            foreach ($byDept as $deptId => $exams) {
                $name = $deptId === 'unassigned' ? '(no department)' : ($deptNames[$deptId] ?? "Dept #{$deptId}");
                $this->line("  {$name} ({$deptId}):");
                foreach ($exams->take(5) as $ex) {
                    $this->line("    └ {$ex->id}: " . substr($ex->exam_title, 0, 80));
                }
                if ($exams->count() > 5) {
                    $this->line("    └ ... and " . ($exams->count() - 5) . " more");
                }
                $this->newLine();
            }
        }

        // ── Summary ──────────────────────────────────────────────────────────
        $total = Exam::count();
        $labeled = Exam::where('academic_year', '!=', '')->whereNotNull('academic_year')->count();

        $this->newLine();
        $this->warn('── Summary ─────────────────────────────────────────────────────────');
        $this->line("Total exams: {$total}");
        $this->line("Already labeled: {$labeled}");
        $this->line("Auto-labeled this run: " . count($titleUpdates));
        $this->line("Still unlabeled: {$stillUnlabeled->count()}");

        if (!$force && !empty($titleUpdates)) {
            $this->newLine();
            $this->warn("Re-run with --force to commit the " . count($titleUpdates) . " auto-extracted years.");
        }

        return self::SUCCESS;
    }
}
