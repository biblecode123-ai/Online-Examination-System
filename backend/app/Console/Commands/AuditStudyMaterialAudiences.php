<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class AuditStudyMaterialAudiences extends Command
{
    protected $signature = 'audit:study-material-audiences {--json : Output as JSON}';
    protected $description = 'Report short-note audience values (public/premium/tutorial/specific) per department';

    public function handle(): int
    {
        // Only short_notes (the "notes" content type)
        $query = DB::table('study_materials')
            ->where('type', 'short_note')
            ->where('is_active', 1);

        if (! DB::getSchemaBuilder()->hasColumn('study_materials', 'audience')) {
            $this->error('study_materials.audience column does not exist — run migrations first.');
            return self::FAILURE;
        }

        $query->leftJoin('departments', 'study_materials.department_id', '=', 'departments.id');

        $rows = $query->select(
            'departments.id as dept_id',
            'departments.name as dept_name',
            'study_materials.audience',
            DB::raw('COUNT(*) as cnt')
        )
            ->groupBy('departments.id', 'departments.name', 'study_materials.audience')
            ->orderBy('departments.name')
            ->orderByRaw("FIELD(study_materials.audience, 'public','premium','tutorial','specific')")
            ->get();

        // ── Summary totals ───────────────────────────────────────────────
        $allRows = DB::table('study_materials')
            ->where('type', 'short_note')
            ->where('is_active', 1)
            ->select('audience', DB::raw('COUNT(*) as cnt'))
            ->groupBy('audience')
            ->get();

        $totalNotes = $allRows->sum('cnt');

        if ($this->option('json')) {
            $this->line(json_encode([
                'total' => $totalNotes,
                'by_audience' => $allRows->keyBy('audience')->map(fn($r) => $r->cnt)->toArray(),
                'by_department' => $rows->toArray(),
            ]));
            return self::SUCCESS;
        }

        // ── Table output ─────────────────────────────────────────────────
        $this->info("Study Material Audiences — {$totalNotes} active short notes total\n");

        $this->line('Global breakdown:');
        foreach ($allRows as $r) {
            $this->line("  {$r->audience}: {$r->cnt}");
        }

        $this->newLine();
        $this->table(
            ['Department', 'public', 'premium', 'tutorial', 'specific'],
            $rows->groupBy('dept_id')->map(function ($group, $deptId) {
                $deptName = $group->first()->dept_name ?? 'Unassigned';
                $counts = $group->pluck('cnt', 'audience');
                return [
                    $deptName,
                    $counts->get('public', 0),
                    $counts->get('premium', 0),
                    $counts->get('tutorial', 0),
                    $counts->get('specific', 0),
                ];
            })->values()
        );

        // Count departments with only premium/tutorial notes (may need backfill)
        $premiumOnlyDepts = $rows->groupBy('dept_id')->filter(function ($group) {
            $audiences = $group->pluck('audience')->toArray();
            return empty(array_intersect($audiences, ['public', 'specific']));
        });

        if ($premiumOnlyDepts->isNotEmpty()) {
            $this->warn("\n⚠ {$premiumOnlyDepts->count()} department(s) have ONLY premium/tutorial notes (no public access):");
            foreach ($premiumOnlyDepts as $deptId => $group) {
                $this->line("  Dept {$deptId}: {$group->first()->dept_name}");
            }
        }

        return self::SUCCESS;
    }
}
