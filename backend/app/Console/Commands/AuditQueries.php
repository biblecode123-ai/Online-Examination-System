<?php
namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class AuditQueries extends Command
{
    protected $signature = 'audit:queries';
    protected $description = 'Run representative queries and report slow queries and N+1 patterns';

    public function handle()
    {
        $this->info('Starting query audit...');
        $slowThreshold = 200; // ms
        $slowQueries = [];
        $queries = [];
        DB::listen(function ($query) use (&$queries, $slowThreshold, &$slowQueries) {
            $queries[] = $query;
            if ($query->time > $slowThreshold) {
                $slowQueries[] = $query;
            }
        });

        // 1. List exams with category (limit to avoid huge loads)
        DB::table('exams')
            ->leftJoin('exam_categories', 'exams.category_id', '=', 'exam_categories.id')
            ->select('exams.id')
            ->limit(1000)
            ->get();

        // 2. Fetch departments per exam to detect N+1
        $exams = DB::table('exams')->select('id', 'department_id')->limit(200)->get();
        foreach ($exams as $exam) {
            if ($exam->department_id) {
                DB::table('departments')->where('id', $exam->department_id)->first();
            }
        }

        // 3. Count exams per category (aggregated)
        DB::table('exams')
            ->leftJoin('exam_categories', 'exams.category_id', '=', 'exam_categories.id')
            ->select('exam_categories.name', DB::raw('COUNT(*) as cnt'))
            ->groupBy('exam_categories.name')
            ->get();

        $this->info('Query audit completed.');
        $this->line('---');
        $this->line('Total queries executed: ' . count($queries));
        $this->line('Slow queries (> ' . $slowThreshold . ' ms): ' . count($slowQueries));
        if (!empty($slowQueries)) {
            $this->line('Slow query details:');
            foreach ($slowQueries as $sq) {
                $this->line('- ' . $sq->sql . ' [' . $sq->time . ' ms]');
            }
        }
        $deptFetches = array_filter($queries, function ($q) {
            return strpos($q->sql, 'from `departments`') !== false;
        });
        if (count($deptFetches) > 10) {
            $this->warn('Potential N+1 detected: fetched departments ' . count($deptFetches) . ' times. Consider eager loading.');
        }
        // Write markdown report
        $reportPath = base_path('audit_query_report.md');
        $report = "# Query Performance Audit\n\n";
        $report .= "Total queries executed: " . count($queries) . "\n\n";
        $report .= "Slow queries (> {$slowThreshold} ms): " . count($slowQueries) . "\n\n";
        foreach ($slowQueries as $sq) {
            $report .= "- `{$sq->sql}` ({$sq->time} ms)\n";
        }
        $report .= "\nPotential N+1 department fetches: " . count($deptFetches) . "\n";
        file_put_contents($reportPath, $report);
        $this->info('Report written to ' . $reportPath);
    }
}
?>
