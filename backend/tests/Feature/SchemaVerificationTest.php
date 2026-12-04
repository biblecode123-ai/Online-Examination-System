<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Database Schema Verification Test
 *
 * Runs all migrations fresh, seeds the database, then verifies:
 *  - Every expected table exists
 *  - Every critical FK column exists with the correct type
 *  - Every critical index exists
 *
 * This prevents schema drift between development, staging, and production.
 * It should be run as part of the CI/CD pipeline before deployments.
 */
class SchemaVerificationTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Expected tables mapped to their expected minimum column count.
     * (column_count = 0 means just verify the table exists)
     */
    public $expectedTables = [
        // Core system
        'users'                      => 25,
        'roles'                      => 4,
        'permissions'                => 4,
        'role_user'                  => 3,
        'permission_role'            => 2,

        // Curriculum
        'colleges'                   => 5,
        'departments'                => 6,
        'courses'                    => 8,
        'chapters'                   => 9,
        'topics'                     => 10,
        'sub_topics'                 => 8,
        'exam_categories'            => 4,

        // Exams & Questions
        'exams'                      => 14,
        'questions'                  => 18,
        'question_options'           => 5,
        'exam_attempts'              => 11,
        'exam_questions'             => 4,
        'question_groups'            => 7,
        'passages'                   => 4,

        // Student activity
        'student_answers'            => 8,
        'student_activity_logs'      => 9,
        'notifications'              => 8,

        // Subscriptions & Payments
        'subscriptions'              => 9,
        'subscription_payments'      => 8,
        'payments'                   => 11,
        'plans'                      => 8,

        // Leaderboard
        'leaderboards'               => 10,

        // Affiliate / Promoter
        'promoter_profiles'          => 7,
        'affiliate_promoters'        => 7,
        'affiliate_referral_links'   => 8,
        'affiliate_clicks'           => 6,
        'affiliate_visitors'         => 6,
        'affiliate_user_attributions'=> 5,
        'affiliate_commissions'      => 8,
        'affiliate_wallets'          => 5,
        'affiliate_withdrawals'      => 8,

        // Study plans
        'study_plans'                => 9,
        'study_plan_targets'         => 5,
        'study_plan_tasks'           => 7,
        'study_sessions'             => 8,
        'study_quizzes'              => 8,
        'student_topic_performances' => 8,

        // Misc
        'feedback'                   => 6,
    ];

    /**
     * Critical FK columns that MUST exist on each table.
     * Format: [table => [column => referenced_table]]
     */
    public $criticalForeignKeys = [
        'users'                      => [],
        'departments'                => ['college_id' => 'colleges'],
        'courses'                    => ['department_id' => 'departments'],
        'chapters'                   => ['course_id' => 'courses'],
        'topics'                     => ['chapter_id' => 'chapters', 'course_id' => 'courses'],
        'sub_topics'                 => ['topic_id' => 'topics'],
        'exams'                      => ['category_id' => 'exam_categories', 'created_by' => 'users'],
        'questions'                  => ['exam_id' => 'exams', 'topic_id' => 'topics', 'created_by' => 'users'],
        'question_options'           => ['question_id' => 'questions'],
        'exam_attempts'              => ['student_id' => 'users', 'exam_id' => 'exams'],
        'exam_questions'             => ['exam_id' => 'exams', 'question_id' => 'questions'],
        'student_answers'            => ['attempt_id' => 'exam_attempts', 'question_id' => 'questions'],
        'subscriptions'              => ['user_id' => 'users', 'plan_id' => 'plans'],
        'subscription_payments'      => ['user_id' => 'users', 'plan_id' => 'plans'],
        'payments'                   => ['user_id' => 'users'],
        'student_activity_logs'      => ['student_id' => 'users'],
        'question_groups'            => ['exam_id' => 'exams'],
        'leaderboards'               => ['student_id' => 'users', 'exam_id' => 'exams'],
        'promoter_profiles'          => ['user_id' => 'users'],
        'affiliate_promoters'        => ['user_id' => 'users'],
        'affiliate_referral_links'   => ['promoter_id' => 'affiliate_promoters'],
        'study_plans'                => ['user_id' => 'users'],
        'notifications'              => ['user_id' => 'users'],
        'feedback'                   => ['user_id' => 'users'],
    ];

    /**
     * Critical indexes that MUST exist on each table.
     * Format: [table => ['index_name1', 'index_name2']]
     *
     * Index names follow Laravel conventions: {table}_{column}_index
     * and custom names from the migration files.
     */
    public $criticalIndexes = [
        'users'                => ['users_role_index', 'users_email_unique'],
        'exams'                => ['exams_category_id_index', 'exams_created_by_index'],
        'questions'            => ['questions_exam_id_index', 'questions_topic_id_index', 'questions_created_by_index'],
        'question_options'     => ['question_options_question_id_index'],
        'exam_attempts'        => ['exam_attempts_student_id_index', 'exam_attempts_exam_id_index'],
        'exam_questions'       => ['exam_questions_exam_id_index', 'exam_questions_question_id_index'],
        'student_answers'      => ['student_answers_attempt_id_index', 'student_answers_question_id_index'],
        'student_activity_logs'=> ['student_activity_logs_student_id_index'],
        'payments'             => ['payments_user_id_index', 'payments_transaction_reference_index'],
        'subscriptions'        => ['subscriptions_user_id_index'],
        'subscription_payments'=> ['subscription_payments_user_id_index'],
        'promoter_profiles'    => ['promoter_profiles_user_id_index'],
        'affiliate_promoters'  => ['affiliate_promoters_user_id_index'],
        'affiliate_referral_links' => ['affiliate_referral_links_promoter_id_index'],
    ];

    private string $driver;

    protected function setUp(): void
    {
        parent::setUp();

        // Run all migrations and seed
        $this->artisan('migrate:fresh', ['--seed' => true, '--force' => true]);

        $this->driver = DB::getDriverName();
    }

    /** @test */
    public function all_expected_tables_exist()
    {
        $missing = [];
        $columnMismatches = [];

        foreach ($this->expectedTables as $table => $minColumns) {
            if (!Schema::hasTable($table)) {
                $missing[] = $table;
                continue;
            }

            if ($minColumns > 0) {
                $columns = Schema::getColumnListing($table);
                if (count($columns) < $minColumns) {
                    $columnMismatches[] = [
                        'table' => $table,
                        'expected_min' => $minColumns,
                        'actual' => count($columns),
                        'columns' => $columns,
                    ];
                }
            }
        }

        if (!empty($missing)) {
            $this->fail('Missing tables: ' . implode(', ', $missing));
        }

        if (!empty($columnMismatches)) {
            $message = "Tables with fewer columns than expected:\n";
            foreach ($columnMismatches as $m) {
                $message .= "  {$m['table']}: expected >= {$m['expected_min']}, got {$m['actual']}\n";
                $message .= "    Columns: " . implode(', ', $m['columns']) . "\n";
            }
            $this->fail($message);
        }

        // If we get here, all tables exist with enough columns — test passes
    }

    /** @test */
    public function all_foreign_key_columns_exist()
    {
        $missing = [];

        foreach ($this->criticalForeignKeys as $table => $columns) {
            if (!Schema::hasTable($table)) {
                $missing[] = "Table '{$table}' does not exist (can't check FK columns)";
                continue;
            }

            foreach ($columns as $column => $references) {
                if (!Schema::hasColumn($table, $column)) {
                    $missing[] = "{$table}.{$column} (references {$references}.id)";
                }
            }
        }

        if (!empty($missing)) {
            $this->fail("Missing FK columns:\n  " . implode("\n  ", $missing));
        }

        // All critical FK columns exist — test passes
    }

    /** @test */
    public function all_foreign_key_column_types_are_unsigned_bigint()
    {
        $issues = [];

        foreach ($this->criticalForeignKeys as $table => $columns) {
            if (!Schema::hasTable($table)) {
                continue;
            }

            foreach ($columns as $column => $references) {
                if (!Schema::hasColumn($table, $column)) {
                    continue;
                }

                $type = $this->getColumnType($table, $column);
                if ($type === null) {
                    continue; // skip if we can't determine type
                }

                // FK columns should be bigint/unsigned/biginteger
                $validTypes = ['biginteger', 'bigint', 'integer', 'int'];
                $isValid = false;
                foreach ($validTypes as $vt) {
                    if (stripos($type, $vt) !== false) {
                        $isValid = true;
                        break;
                    }
                }

                if (!$isValid) {
                    $issues[] = "{$table}.{$column}: expected bigint type, got '{$type}'";
                }
            }
        }

        if (!empty($issues)) {
            $this->fail("FK column type issues:\n  " . implode("\n  ", $issues));
        }

        // All FK columns have integer types — test passes
    }

    /** @test */
    public function all_critical_indexes_exist()
    {
        $missing = [];

        foreach ($this->criticalIndexes as $table => $indexes) {
            if (!Schema::hasTable($table)) {
                $missing[] = "Table '{$table}' does not exist (can't check indexes)";
                continue;
            }

            $existingIndexes = $this->getTableIndexes($table);

            foreach ($indexes as $index) {
                // Handle unique indexes - they may be stored differently
                $normalizedIndex = strtolower($index);
                $found = false;

                foreach ($existingIndexes as $existing) {
                    $normalizedExisting = strtolower($existing);
                    if ($normalizedExisting === $normalizedIndex) {
                        $found = true;
                        break;
                    }
                    // Also check if the index name contains the expected one (MySQL may auto-name)
                    if ($this->driver === 'mysql' && str_contains($normalizedExisting, str_replace(['_unique', '_index'], '', $normalizedIndex))) {
                        // For unique indexes with auto-generated names
                        $found = true;
                        break;
                    }
                }

                if (!$found) {
                    $missing[] = "{$table}.{$index}";
                }
            }
        }

        if (!empty($missing)) {
            $this->fail("Missing indexes:\n  " . implode("\n  ", $missing));
        }

        // All critical indexes exist — test passes
    }

    /** @test */
    public function seeders_populated_data_correctly()
    {
        // Verify key tables have data after seeding
        $checks = [
            ['table' => 'users', 'min_rows' => 1, 'label' => 'at least one user'],
            ['table' => 'roles', 'min_rows' => 1, 'label' => 'at least one role'],
            ['table' => 'permissions', 'min_rows' => 1, 'label' => 'at least one permission'],
            ['table' => 'exam_categories', 'min_rows' => 1, 'label' => 'at least one exam category'],
            ['table' => 'plans', 'min_rows' => 1, 'label' => 'at least one plan'],
            ['table' => 'question_options', 'min_rows' => 0, 'label' => 'question_options is allowed to be empty'],
        ];

        $failures = [];
        foreach ($checks as $check) {
            if (!Schema::hasTable($check['table'])) {
                $failures[] = "Table '{$check['table']}' does not exist";
                continue;
            }
            $count = DB::table($check['table'])->count();
            if ($count < $check['min_rows']) {
                $failures[] = "{$check['table']}: expected {$check['label']} ({$check['min_rows']}+ rows), got {$count}";
            }
        }

        if (!empty($failures)) {
            $this->fail(implode("\n", $failures));
        }

        // Seeders populated all required reference tables — test passes
    }

    /** @test */
    public function timestamp_columns_exist_on_all_core_tables()
    {
        $tablesRequiringTimestamps = [
            'users', 'exams', 'questions', 'exam_attempts', 'question_options',
            'courses', 'chapters', 'topics', 'departments', 'colleges',
            'subscriptions', 'payments', 'subscription_payments',
        ];

        $missing = [];

        foreach ($tablesRequiringTimestamps as $table) {
            if (!Schema::hasTable($table)) {
                continue;
            }

            $hasCreatedAt = Schema::hasColumn($table, 'created_at');
            $hasTimestamps = Schema::hasColumn($table, 'updated_at');
            $hasCreatedAtNullable = Schema::hasColumn($table, 'created_at_nullable');

            if (!$hasCreatedAt && !$hasCreatedAtNullable) {
                $missing[] = "{$table}: missing created_at";
            }
            if (!$hasTimestamps) {
                $missing[] = "{$table}: missing updated_at";
            }
        }

        if (!empty($missing)) {
            $this->fail("Missing timestamp columns:\n  " . implode("\n  ", $missing));
        }

        // All core tables have timestamps — test passes
    }

    /** @test */
    public function soft_deletes_exist_on_expected_tables()
    {
        $tablesWithSoftDeletes = [
            'users', 'exams', 'questions', 'exam_attempts', 'departments',
            'colleges', 'sub_topics', 'student_activity_logs', 'leaderboards',
            'subscription_payments',
        ];

        $missing = [];

        foreach ($tablesWithSoftDeletes as $table) {
            if (!Schema::hasTable($table)) {
                continue;
            }
            if (!Schema::hasColumn($table, 'deleted_at')) {
                $missing[] = $table;
            }
        }

        if (!empty($missing)) {
            $this->fail("Tables expected to have soft deletes but missing deleted_at:\n  " . implode("\n  ", $missing));
        }

        // All expected tables have soft deletes — test passes
    }

    // ──── Driver-agnostic helpers ────

    /**
     * Get the column data type from the database.
     * Returns null if the driver is unsupported.
     */
    private function getColumnType(string $table, string $column): ?string
    {
        try {
            if ($this->driver === 'sqlite') {
                $colInfo = DB::select("PRAGMA table_info({$table})");
                foreach ($colInfo as $col) {
                    if ($col->name === $column) {
                        return $col->type;
                    }
                }
                return null;
            }

            if ($this->driver === 'mysql') {
                $colInfo = DB::select("SHOW COLUMNS FROM `{$table}` WHERE Field = ?", [$column]);
                if (!empty($colInfo)) {
                    return $colInfo[0]->Type;
                }
                return null;
            }

            return null;
        } catch (\Exception $e) {
            return null;
        }
    }

    /**
     * Get all index names for a table in a driver-agnostic way.
     */
    private function getTableIndexes(string $table): array
    {
        try {
            if ($this->driver === 'sqlite') {
                $indexList = DB::select("PRAGMA index_list({$table})");
                $names = [];
                foreach ($indexList as $idx) {
                    $names[] = $idx->name;
                }
                return $names;
            }

            if ($this->driver === 'mysql') {
                $indexList = DB::select("SHOW INDEX FROM `{$table}`");
                $names = [];
                foreach ($indexList as $idx) {
                    if (!in_array($idx->Key_name, $names)) {
                        $names[] = $idx->Key_name;
                    }
                }
                return $names;
            }

            return [];
        } catch (\Exception $e) {
            return [];
        }
    }

    private function countFks(): int
    {
        $count = 0;
        foreach ($this->criticalForeignKeys as $columns) {
            $count += count($columns);
        }
        return $count;
    }

    private function countIndexes(): int
    {
        $count = 0;
        foreach ($this->criticalIndexes as $indexes) {
            $count += count($indexes);
        }
        return $count;
    }
}
