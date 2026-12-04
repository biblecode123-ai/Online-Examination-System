<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class AnalyzeOrphanedRecords extends Command
{
    protected $signature = 'db:analyze-orphans
        {--fix : Delete orphaned records instead of just reporting}
        {--dry-run : Show what would be deleted without actually deleting}
        {--min-orphans=0 : Only report relationships with at least N orphans}
        {--format=table : Output format: table, json, csv}
        {--sample=5 : Number of sample orphan IDs to show per relationship}';

    protected $description = 'Analyze all FK relationships and report orphaned records (rows pointing to non-existent parents)';

    /**
     * Each FK relationship: [child_table, child_column, parent_table, parent_column, nullable]
     * Ordered from leaf to root so --fix mode can safely resolve orphans bottom-up.
     */
    protected array $relationships = [
        // ===== Leaf / high-dependency tables =====
        ['student_answers',                'attempt_id',  'exam_attempts',            'id', false],
        ['student_answers',                'question_id', 'questions',                'id', false],
        ['exam_questions',                 'exam_id',     'exams',                    'id', false],
        ['exam_questions',                 'question_id', 'questions',                'id', false],
        ['question_options',               'question_id', 'questions',                'id', false],
        ['question_statistics',            'question_id', 'questions',                'id', false],
        ['option_statistics',              'option_id',   'question_options',         'id', false],
        ['study_quiz_answers',             'quiz_id',     'study_quizzes',            'id', false],
        ['essay_answers',                  'question_id', 'questions',                'id', false],
        ['essay_answers',                  'attempt_id',  'exam_attempts',            'id', false],
        ['blank_answers',                  'question_id', 'questions',                'id', false],
        ['blank_answers',                  'attempt_id',  'exam_attempts',            'id', false],
        ['matching_pairs',                 'question_id', 'questions',                'id', false],
        ['question_visualizations',        'question_id', 'questions',                'id', false],
        ['ai_content_suggestions',         'question_id', 'questions',                'id', true],
        ['study_material_analyses',        'study_material_id', 'study_materials',   'id', false],
        ['study_material_analyses',        'user_id',     'users',                    'id', false],
        ['points_ledger',                  'user_id',     'users',                    'id', false],
        ['leaderboard_snapshots',          'user_id',     'users',                    'id', false],
        ['fraud_logs',                     'user_id',     'users',                    'id', false],
        ['user_activity_sessions',         'user_id',     'users',                    'id', false],
        ['user_rewards',                   'user_id',     'users',                    'id', false],

        // ===== Exam attempts and results =====
        ['exam_attempts',                  'student_id',  'users',                    'id', true],
        ['exam_attempts',                  'exam_id',     'exams',                    'id', false],

        // ===== Questions =====
        ['questions',                      'exam_id',     'exams',                    'id', false],
        ['questions',                      'topic_id',    'topics',                   'id', false],
        ['questions',                      'created_by',  'users',                    'id', false],
        ['questions',                      'passage_id',  'passages',                 'id', true],
        ['questions',                      'group_id',    'question_groups',          'id', true],
        ['questions',                      'sub_topic_id','sub_topics',               'id', true],
        ['questions',                      'course_id',   'courses',                  'id', true],
        ['questions',                      'chapter_id',  'chapters',                 'id', true],

        // ===== Exams =====
        ['exams',                          'category_id', 'exam_categories',          'id', false],
        ['exams',                          'created_by',  'users',                    'id', false],
        ['exams',                          'department_id','departments',             'id', true],
        ['exams',                          'course_id',   'courses',                  'id', true],

        // ===== Subscriptions and payments =====
        ['subscriptions',                  'user_id',     'users',                    'id', false],
        ['subscriptions',                  'plan_id',     'plans',                    'id', true],
        ['subscriptions',                  'created_by',  'users',                    'id', true],
        ['subscription_payments',          'user_id',     'users',                    'id', false],
        ['subscription_payments',          'plan_id',     'plans',                    'id', false],
        ['subscription_payments',          'admin_id',    'users',                    'id', true],
        ['payments',                       'user_id',     'users',                    'id', false],
        ['payments',                       'subscription_id', 'subscriptions',       'id', true],

        // ===== Curriculum structure =====
        ['courses',                        'department_id','departments',             'id', true],
        ['chapters',                       'course_id',   'courses',                  'id', true],
        ['topics',                         'chapter_id',  'chapters',                 'id', true],
        ['topics',                         'course_id',   'courses',                  'id', true],
        ['sub_topics',                     'topic_id',    'topics',                   'id', false],
        ['departments',                    'college_id',  'colleges',                 'id', false],

        // ===== Question groups and passages =====
        ['question_groups',                'exam_id',     'exams',                    'id', false],

        // ===== Activity and notifications =====
        ['student_activity_logs',          'student_id',  'users',                    'id', false],
        ['student_activity_logs',          'activity_by', 'users',                    'id', true],
        ['user_activity_logs',             'student_id',  'users',                    'id', false],
        ['notifications',                  'user_id',     'users',                    'id', false],
        ['notifications',                  'created_by',  'users',                    'id', true],

        // ===== Study plans and sessions =====
        ['study_plans',                    'user_id',     'users',                    'id', false],
        ['study_plan_targets',             'study_plan_id','study_plans',             'id', false],
        ['study_plan_availabilities',      'study_plan_id','study_plans',             'id', false],
        ['study_plan_tasks',               'study_plan_id','study_plans',             'id', false],
        ['study_sessions',                 'user_id',     'users',                    'id', false],
        ['study_quizzes',                  'user_id',     'users',                    'id', false],
        ['student_topic_performances',     'user_id',     'users',                    'id', false],
        ['student_topic_performances',     'topic_id',    'topics',                   'id', false],

        // ===== Study materials =====
        ['study_materials',                'department_id','departments',             'id', true],
        ['study_materials',                'course_id',    'courses',                 'id', true],
        ['study_materials',                'chapter_id',   'chapters',                'id', true],
        ['study_materials',                'topic_id',     'topics',                  'id', true],
        ['study_materials',                'sub_topic_id', 'sub_topics',              'id', true],

        // ===== Student preferences and profiles =====
        ['student_exam_preferences',       'student_id',   'users',                   'id', false],
        ['student_learning_profiles',      'user_id',      'users',                   'id', false],
        ['student_mastery_profiles',       'user_id',      'users',                   'id', false],
        ['adaptive_learning_sessions',     'user_id',      'users',                   'id', false],
        ['student_behavior_metrics',       'user_id',      'users',                   'id', false],

        // ===== Teacher system =====
        ['teacher_students',               'teacher_id',   'users',                   'id', false],
        ['teacher_students',               'student_id',   'users',                   'id', false],
        ['exam_students',                  'exam_id',      'exams',                   'id', false],
        ['exam_students',                  'student_id',   'users',                   'id', false],

        // ===== Other user-linked tables =====
        ['milestones',                     'user_id',      'users',                   'id', false],
        ['job_preferences',                'user_id',      'users',                   'id', false],
        ['feedback',                       'user_id',      'users',                   'id', true],
        ['student_testimonials',           'user_id',      'users',                   'id', false],
        ['source_documents',               'uploaded_by',  'users',                   'id', true],

        // ===== Leaderboards =====
        ['leaderboards',                   'student_id',   'users',                   'id', false],
        ['leaderboards',                   'exam_id',      'exams',                   'id', false],

        // ===== Affiliate / promoter system =====
        ['promoter_profiles',              'user_id',      'users',                   'id', false],
        ['affiliate_promoters',            'user_id',      'users',                   'id', false],
        ['affiliate_referral_links',       'promoter_id',  'affiliate_promoters',     'id', false],
        ['affiliate_clicks',               'link_id',      'affiliate_referral_links','id', true],
        ['affiliate_visitors',             'link_id',      'affiliate_referral_links','id', true],
        ['affiliate_user_attributions',    'visitor_id',   'affiliate_visitors',      'id', false],
        ['affiliate_user_attributions',    'user_id',      'users',                   'id', false],
        ['affiliate_user_engagements',     'attribution_id','affiliate_user_attributions', 'id', false],
        ['affiliate_ad_revenues',          'attribution_id','affiliate_user_attributions', 'id', false],
        ['affiliate_premium_commissions',  'commission_id','affiliate_commissions',   'id', false],
        ['affiliate_commissions',          'attribution_id','affiliate_user_attributions','id', false],
        ['affiliate_commissions',          'promoter_id',  'affiliate_promoters',     'id', false],
        ['affiliate_wallets',              'promoter_id',  'affiliate_promoters',     'id', false],
        ['affiliate_withdrawals',          'wallet_id',    'affiliate_wallets',       'id', false],
        ['affiliate_fraud_logs',           'click_id',     'affiliate_clicks',        'id', true],
    ];

    public function handle(): int
    {
        $this->info('🔍 Ofijan Orphan Record Analyzer');
        $this->line('Scanning all FK relationships for orphaned records...');
        $this->line('');

        $minOrphans = (int) $this->option('min-orphans');
        $sampleSize = (int) $this->option('sample');
        $fixMode = (bool) $this->option('fix');
        $dryRun = (bool) $this->option('dry-run');
        $format = $this->option('format');

        $results = [];
        $totalOrphans = 0;
        $totalRelationshipsChecked = 0;
        $totalDeleted = 0;

        foreach ($this->relationships as $rel) {
            [$childTable, $childColumn, $parentTable, $parentColumn, $nullable] = $rel;

            // Skip if child table or column doesn't exist
            if (!Schema::hasTable($childTable) || !Schema::hasColumn($childTable, $childColumn)) {
                continue;
            }

            // If parent table doesn't exist, all non-null child values are orphans
            if (!Schema::hasTable($parentTable)) {
                $orphanCount = DB::table($childTable)->whereNotNull($childColumn)->count();
                if ($orphanCount > 0) {
                    $message = "Table '{$parentTable}' does not exist — all {$orphanCount} non-null values in {$childTable}.{$childColumn} are effectively orphans.";
                    $this->warn($message);
                    $results[] = [
                        'child_table'   => $childTable,
                        'child_column'  => $childColumn,
                        'parent_table'  => $parentTable,
                        'parent_column' => $parentColumn,
                        'orphan_count'  => $orphanCount,
                        'sample_ids'    => [],
                        'nullable'      => $nullable,
                    ];
                    $totalOrphans += $orphanCount;
                }
                continue;
            }

            // Skip if parent column doesn't exist
            if (!Schema::hasColumn($parentTable, $parentColumn)) {
                continue;
            }

            $totalRelationshipsChecked++;

            // LEFT JOIN: child rows where the FK doesn't match any parent row
            $query = DB::table($childTable)
                ->leftJoin($parentTable, "{$childTable}.{$childColumn}", '=', "{$parentTable}.{$parentColumn}")
                ->whereNotNull("{$childTable}.{$childColumn}")
                ->whereNull("{$parentTable}.{$parentColumn}");

            $orphanCount = $query->count();

            // Sample orphan IDs
            $sampleIds = [];
            if ($orphanCount > 0 && $sampleSize > 0) {
                $sampleRows = $query
                    ->select("{$childTable}.id", "{$childTable}.{$childColumn}")
                    ->limit($sampleSize)
                    ->get();
                $sampleIds = $sampleRows->map(fn ($row) => "ID:{$row->id}, {$childColumn}:{$row->{$childColumn}}")->toArray();
            }

            $results[] = [
                'child_table'   => $childTable,
                'child_column'  => $childColumn,
                'parent_table'  => $parentTable,
                'parent_column' => $parentColumn,
                'orphan_count'  => $orphanCount,
                'sample_ids'    => $sampleIds,
                'nullable'      => $nullable,
            ];

            $totalOrphans += $orphanCount;
        }

        // Check if any orphans were found (above the --min-orphans threshold)
        $hasOrphans = false;
        foreach ($results as $r) {
            if ($r['orphan_count'] >= $minOrphans && $r['orphan_count'] > 0) {
                $hasOrphans = true;
                break;
            }
        }

        if (!$hasOrphans) {
            $this->info("✅ No orphaned records found across {$totalRelationshipsChecked} FK relationships!");
            if ($format === 'json') {
                $this->line(json_encode([
                    'status'                     => 'clean',
                    'total_relationships_checked' => $totalRelationshipsChecked,
                    'total_orphans'               => 0,
                    'relationships'               => $results,
                ], JSON_PRETTY_PRINT));
            }

            return 0;
        }

        // Build output rows
        $outputRows = [];
        foreach ($results as $r) {
            if ($r['orphan_count'] < $minOrphans || $r['orphan_count'] === 0) {
                continue;
            }

            $severity = $r['nullable'] ? 'WARN' : 'CRIT';
            $icon = $r['nullable'] ? '🟡' : '🔴';

            $outputRows[] = [
                'icon'            => $icon,
                'child'           => "{$r['child_table']}.{$r['child_column']}",
                'parent'          => "{$r['parent_table']}.{$r['parent_column']}",
                'orphans'         => $r['orphan_count'],
                'nullable'        => $r['nullable'] ? 'Yes' : 'No',
                'severity'        => $severity,
                'recommendation'  => $r['nullable'] ? 'Set to NULL' : 'Delete orphans',
            ];
        }

        // Sort: critical first, then by count descending
        usort($outputRows, function ($a, $b) {
            if ($a['severity'] !== $b['severity']) {
                return $a['severity'] === 'CRIT' ? -1 : 1;
            }
            return $b['orphans'] - $a['orphans'];
        });

        // === OUTPUT ===
        if ($format === 'json') {
            $this->line(json_encode([
                'status'                       => 'orphans_found',
                'total_relationships_checked'   => $totalRelationshipsChecked,
                'total_orphans'                 => $totalOrphans,
                'relationships_with_orphans'    => count($outputRows),
                'relationships'                 => $results,
            ], JSON_PRETTY_PRINT));
        } elseif ($format === 'csv') {
            $this->line('severity,child_table,child_column,parent_table,parent_column,orphan_count,nullable,recommendation');
            foreach ($outputRows as $row) {
                $this->line(implode(',', [
                    $row['severity'],
                    $row['child'],
                    $row['parent'],
                    $row['orphans'],
                    $row['nullable'],
                    $row['recommendation'],
                ]));
            }
        } else {
            $this->warn("\n⚠️  Found {$totalOrphans} orphaned records across " . count($outputRows) . ' FK relationships!');
            $this->line('');

            $headers = ['', 'Child (table.column)', 'Parent (table.column)', 'Orphans', 'Nullable', 'Recommendation'];
            $tableRows = array_map(fn ($r) => [$r['icon'], $r['child'], $r['parent'], $r['orphans'], $r['nullable'], $r['recommendation']], $outputRows);
            $this->table($headers, $tableRows);

            // Sample IDs
            $needsSampleHeader = true;
            foreach ($results as $r) {
                if ($r['orphan_count'] < $minOrphans || $r['orphan_count'] === 0 || empty($r['sample_ids'])) {
                    continue;
                }
                if ($needsSampleHeader) {
                    $this->line("\n--- Sample Orphan IDs ---");
                    $needsSampleHeader = false;
                }
                $this->line("  {$r['child_table']}.{$r['child_column']} -> {$r['parent_table']} ({$r['orphan_count']} orphans):");
                foreach ($r['sample_ids'] as $sample) {
                    $this->line("    └─ {$sample}");
                }
            }
        }

        $this->line('');

        // Summary
        $criticalOrphans = 0;
        foreach ($results as $r) {
            if (!$r['nullable']) {
                $criticalOrphans += $r['orphan_count'];
            }
        }

        $this->info('📊 Summary:');
        $this->line("  FK relationships checked:  {$totalRelationshipsChecked}");
        $this->line("  Total orphans found:       {$totalOrphans}");
        $this->line("  Critical (non-nullable FK): {$criticalOrphans}");
        $this->line("  Low-severity (nullable FK): " . ($totalOrphans - $criticalOrphans));

        // === FIX MODE ===
        if ($fixMode || $dryRun) {
            $this->line("\n--- Cleanup ---");
            if ($dryRun) {
                $this->info('[DRY RUN] No records will be modified.');
            }

            // Process leaf-to-root (bottom-up) for safe deletion
            foreach ($results as $r) {
                if ($r['orphan_count'] < $minOrphans || $r['orphan_count'] === 0) {
                    continue;
                }

                $table = $r['child_table'];
                $column = $r['child_column'];

                if ($r['nullable']) {
                    // Set nullable FK orphans to NULL
                    $this->line("  {$table}.{$column}: setting to NULL for {$r['orphan_count']} orphans...");
                    if (!$dryRun) {
                        $affected = DB::table($table)
                            ->whereNotNull($column)
                            ->whereNotIn($column, function ($q) use ($r) {
                                $q->select('id')->from($r['parent_table']);
                            })
                            ->update([$column => null]);
                        $totalDeleted += $affected;
                        $this->line("    ✅ {$affected} rows updated.");
                    }
                } else {
                    // Delete orphaned child rows (non-nullable FK)
                    $this->line("  {$table}.{$column}: deleting {$r['orphan_count']} orphans...");
                    if (!$dryRun) {
                        $idsToDelete = DB::table($table)
                            ->leftJoin($r['parent_table'], "{$table}.{$column}", '=', "{$r['parent_table']}.{$r['parent_column']}")
                            ->whereNotNull("{$table}.{$column}")
                            ->whereNull("{$r['parent_table']}.{$r['parent_column']}")
                            ->pluck("{$table}.id");

                        // Delete in chunks to avoid locking large tables
                        foreach ($idsToDelete->chunk(500) as $chunk) {
                            $affected = DB::table($table)->whereIn('id', $chunk)->delete();
                            $totalDeleted += $affected;
                        }
                        $this->line("    ✅ orphans deleted.");
                    }
                }
            }

            if (!$dryRun) {
                $this->info("\n✅ Cleanup complete! {$totalDeleted} orphan records resolved.");
                $this->line('   Run db:analyze-orphans again to verify no orphans remain.');
            }
        }

        if (!$fixMode && !$dryRun && $totalOrphans > 0) {
            $this->line('');
            $this->line('💡 Tip: Run with --dry-run to preview, or --fix to automatically resolve.');
            $this->line('   Nullable FK orphans → set to NULL');
            $this->line('   Non-nullable FK orphans → deleted (bottom-up, safe)');
        }

        return $totalOrphans > 0 ? 1 : 0;
    }
}
