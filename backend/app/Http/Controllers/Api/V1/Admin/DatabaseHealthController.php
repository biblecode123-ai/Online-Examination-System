<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class DatabaseHealthController extends Controller
{
    /**
     * GET /api/v1/admin/database/index-usage
     *
     * Reports index usage statistics from MySQL's performance_schema.
     * Shows which indexes are actively used vs potentially unused.
     * Requires performance_schema to be enabled on the MySQL server.
     */
    public function indexUsage(): JsonResponse
    {
        try {
            $databaseName = DB::getDatabaseName();
            $driver = DB::getDriverName();

            if ($driver !== 'mysql') {
                return response()->json([
                    'success' => false,
                    'message' => 'Index usage analysis requires MySQL. Current driver: ' . $driver,
                ], 400);
            }

            // Check if performance_schema is accessible
            $perfSchemaEnabled = $this->isPerformanceSchemaAvailable();
            if (!$perfSchemaEnabled) {
                return response()->json([
                    'success' => false,
                    'message' => 'MySQL performance_schema is not enabled or not accessible. ' .
                                 'Enable it in my.cnf: performance_schema=ON and restart MySQL.',
                ], 400);
            }

            // ─── 1. INDEX USAGE: Used vs Unused ─────────────────────────
            $indexUsage = $this->getIndexUsage($databaseName);

            // ─── 2. TABLE-LEVEL IO STATS ────────────────────────────────
            $tableIo = $this->getTableIoStats($databaseName);

            // ─── 3. FULL TABLE SCANS ────────────────────────────────────
            $fullTableScans = $this->getFullTableScanStats($databaseName);

            // ─── 4. UNUSED INDEXES SUMMARY ──────────────────────────────
            $unusedIndexes = array_filter($indexUsage, fn ($idx) => ($idx['total_waits'] ?? 0) == 0 && $idx['index_name'] !== 'PRIMARY');

            // ─── 5. DUPLICATE/OVERLAPPING INDEXES ───────────────────────
            $duplicates = $this->getDuplicateIndexes($databaseName);

            // ─── 6. INDEX SIZE (if innodb_stats available) ──────────────
            $indexSizes = $this->getIndexSizes($databaseName);

            return response()->json([
                'success' => true,
                'data' => [
                    'database' => $databaseName,
                    'analyzed_at' => now()->toIso8601String(),
                    'performance_schema_enabled' => true,
                    'metrics' => [
                        'total_indexes' => count($indexUsage),
                        'used_indexes' => count(array_filter($indexUsage, fn ($idx) => ($idx['total_waits'] ?? 0) > 0)),
                        'unused_indexes' => count($unusedIndexes),
                        'tables_analyzed' => count($tableIo),
                        'possible_duplicates' => count($duplicates),
                    ],
                    'index_usage' => $indexUsage,
                    'unused_indexes' => array_values($unusedIndexes),
                    'table_io' => $tableIo,
                    'full_table_scans' => $fullTableScans,
                    'duplicate_indexes' => $duplicates,
                    'index_sizes' => $indexSizes,
                    'recommendations' => $this->generateRecommendations($unusedIndexes, $duplicates, $fullTableScans),
                ],
            ]);
        } catch (\Exception $e) {
            Log::error('Database health index usage check failed: ' . $e->getMessage(), [
                'trace' => $e->getTraceAsString(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Failed to analyze index usage',
                'error' => config('app.debug') ? $e->getMessage() : 'Internal error',
            ], 500);
        }
    }

    /**
     * Check if performance_schema is available and has required tables.
     */
    private function isPerformanceSchemaAvailable(): bool
    {
        try {
            $result = DB::select("SELECT 1 FROM information_schema.TABLES
                WHERE TABLE_SCHEMA = 'performance_schema'
                AND TABLE_NAME = 'table_io_waits_summary_by_index_usage'
                LIMIT 1");
            return !empty($result);
        } catch (\Exception $e) {
            return false;
        }
    }

    /**
     * Get index usage statistics from performance_schema.
     *
     * Shows every index with its read/write/fetch wait counts.
     * An index with COUNT_STAR = 0 has never been used since the
     * last MySQL server restart (or performance_schema reset).
     */
    private function getIndexUsage(string $databaseName): array
    {
        $results = DB::select("
            SELECT
                UPPER(OBJECT_NAME) AS table_name,
                INDEX_NAME AS index_name,
                COUNT_STAR AS total_waits,
                ROUND(SUM_TIMER_WAIT / 1000000000, 4) AS total_wait_ms,
                COUNT_READ AS read_waits,
                ROUND(SUM_TIMER_READ / 1000000000, 4) AS read_wait_ms,
                COUNT_WRITE AS write_waits,
                ROUND(SUM_TIMER_WRITE / 1000000000, 4) AS write_wait_ms,
                COUNT_FETCH AS fetch_waits,
                ROUND(SUM_TIMER_FETCH / 1000000000, 4) AS fetch_wait_ms,
                COUNT_INSERT AS insert_waits,
                COUNT_UPDATE AS update_waits,
                COUNT_DELETE AS delete_waits
            FROM performance_schema.table_io_waits_summary_by_index_usage
            WHERE OBJECT_SCHEMA = :schema
              AND INDEX_NAME IS NOT NULL
            ORDER BY COUNT_STAR DESC, OBJECT_NAME, INDEX_NAME
        ", ['schema' => $databaseName]);

        return array_map(fn ($row) => [
            'table_name'   => $row->table_name,
            'index_name'   => $row->index_name,
            'total_waits'  => (int) $row->total_waits,
            'total_wait_ms' => (float) $row->total_wait_ms,
            'reads'        => (int) $row->read_waits,
            'read_wait_ms' => (float) $row->read_wait_ms,
            'writes'       => (int) $row->write_waits,
            'write_wait_ms' => (float) $row->write_wait_ms,
            'fetches'      => (int) $row->fetch_waits,
            'fetch_wait_ms' => (float) $row->fetch_wait_ms,
            'inserts'      => (int) $row->insert_waits,
            'updates'      => (int) $row->update_waits,
            'deletes'      => (int) $row->delete_waits,
            'usage_ratio'  => $this->calculateUsageRatio($row),
        ], $results);
    }

    /**
     * Get table-level I/O statistics.
     */
    private function getTableIoStats(string $databaseName): array
    {
        $results = DB::select("
            SELECT
                UPPER(OBJECT_NAME) AS table_name,
                COUNT_STAR AS total_waits,
                ROUND(SUM_TIMER_WAIT / 1000000000, 4) AS total_wait_ms,
                COUNT_READ AS read_waits,
                ROUND(SUM_TIMER_READ / 1000000000, 4) AS read_wait_ms,
                COUNT_WRITE AS write_waits,
                ROUND(SUM_TIMER_WRITE / 1000000000, 4) AS write_wait_ms,
                COUNT_FETCH AS fetch_waits,
                ROUND(SUM_TIMER_FETCH / 1000000000, 4) AS fetch_wait_ms,
                COUNT_INSERT AS insert_waits,
                COUNT_UPDATE AS update_waits,
                COUNT_DELETE AS delete_waits
            FROM performance_schema.table_io_waits_summary_by_table
            WHERE OBJECT_SCHEMA = :schema
            ORDER BY COUNT_STAR DESC
        ", ['schema' => $databaseName]);

        return array_map(fn ($row) => [
            'table_name'    => $row->table_name,
            'total_waits'   => (int) $row->total_waits,
            'total_wait_ms' => (float) $row->total_wait_ms,
            'reads'         => (int) $row->read_waits,
            'read_wait_ms'  => (float) $row->read_wait_ms,
            'writes'        => (int) $row->write_waits,
            'write_wait_ms' => (float) $row->write_wait_ms,
            'fetches'       => (int) $row->fetch_waits,
            'fetch_wait_ms' => (float) $row->fetch_wait_ms,
            'inserts'       => (int) $row->insert_waits,
            'updates'       => (int) $row->update_waits,
            'deletes'       => (int) $row->delete_waits,
        ], $results);
    }

    /**
     * Detect tables that are frequently full-scanned.
     * Joins performance_schema table_io_waits with
     * table_scan information to identify scan-heavy tables.
     */
    private function getFullTableScanStats(string $databaseName): array
    {
        try {
            $results = DB::select("
                SELECT
                    UPPER(t.OBJECT_NAME) AS table_name,
                    t.COUNT_READ AS total_reads,
                    ROUND(t.SUM_TIMER_READ / 1000000000, 4) AS read_wait_ms,
                    ROUND((SELECT MAX(s.COUNT_READ)
                           FROM performance_schema.table_io_waits_summary_by_index_usage s
                           WHERE s.OBJECT_SCHEMA = t.OBJECT_SCHEMA
                             AND s.OBJECT_NAME = t.OBJECT_NAME
                             AND s.INDEX_NAME IS NOT NULL
                             AND s.INDEX_NAME != 'PRIMARY'), 0) AS max_index_reads
                FROM performance_schema.table_io_waits_summary_by_table t
                WHERE t.OBJECT_SCHEMA = :schema
                  AND t.COUNT_READ > 0
                HAVING max_index_reads IS NULL
                    OR (total_reads > max_index_reads * 3)
                ORDER BY total_reads DESC
            ", ['schema' => $databaseName]);

            return array_map(fn ($row) => [
                'table_name'      => $row->table_name,
                'total_reads'     => (int) $row->total_reads,
                'read_wait_ms'    => (float) $row->read_wait_ms,
                'max_index_reads' => (int) ($row->max_index_reads ?? 0),
                'likely_full_scan' => ($row->max_index_reads ?? 0) === 0
                    ? true
                    : ((int) $row->total_reads > ($row->max_index_reads ?? 0) * 3),
            ], $results);
        } catch (\Exception $e) {
            Log::warning('Full table scan detection failed: ' . $e->getMessage());
            return [];
        }
    }

    /**
     * Detect potentially duplicate or overlapping indexes
     * by checking information_schema for indexes sharing
     * the same leading column on the same table.
     */
    private function getDuplicateIndexes(string $databaseName): array
    {
        try {
            // Get all indexes with their columns, grouped by table
            $indexes = DB::select("
                SELECT
                    TABLE_NAME AS table_name,
                    INDEX_NAME AS index_name,
                    COLUMN_NAME AS column_name,
                    SEQ_IN_INDEX AS seq,
                    COLLATION,
                    NON_UNIQUE,
                    INDEX_TYPE,
                    COMMENT
                FROM information_schema.STATISTICS
                WHERE TABLE_SCHEMA = :schema
                  AND INDEX_NAME != 'PRIMARY'
                ORDER BY TABLE_NAME, INDEX_NAME, SEQ_IN_INDEX
            ", ['schema' => $databaseName]);

            // Group by table then by index, extract leading column
            $grouped = [];
            foreach ($indexes as $idx) {
                $table = $idx->table_name;
                $name = $idx->index_name;
                if (!isset($grouped[$table])) {
                    $grouped[$table] = [];
                }
                if (!isset($grouped[$table][$name])) {
                    $grouped[$table][$name] = [
                        'columns' => [],
                        'non_unique' => $idx->non_unique,
                    ];
                }
                $grouped[$table][$name]['columns'][] = $idx->column_name;
            }

            // Find duplicates: indexes on the same table with the same first column
            $duplicates = [];
            foreach ($grouped as $table => $indexes) {
                $indexNames = array_keys($indexes);
                for ($i = 0; $i < count($indexNames); $i++) {
                    for ($j = $i + 1; $j < count($indexNames); $j++) {
                        $a = $indexes[$indexNames[$i]]['columns'];
                        $b = $indexes[$indexNames[$j]]['columns'];

                        if (!empty($a) && !empty($b) && strcasecmp($a[0], $b[0]) === 0) {
                            $duplicates[] = [
                                'table_name'    => $table,
                                'index_a'       => $indexNames[$i],
                                'index_a_columns' => $a,
                                'index_b'       => $indexNames[$j],
                                'index_b_columns' => $b,
                                'overlap'       => $a[0] . ' (leading column)',
                                'recommendation' => count($a) === 1 && count($b) === 1
                                    ? "Consider removing one: identical single-column indexes"
                                    : "Indexes share leading column, consider merging",
                            ];
                        }
                    }
                }
            }

            return $duplicates;
        } catch (\Exception $e) {
            Log::warning('Duplicate index detection failed: ' . $e->getMessage());
            return [];
        }
    }

    /**
     * Get approximate index sizes from information_schema.INNODB_INDEXES
     * (MySQL 8.0+) or fall back to table/index stats.
     */
    private function getIndexSizes(string $databaseName): array
    {
        try {
            // Try the INFORMATION_SCHEMA.INNODB_INDEXES approach (MySQL 5.7+)
            $mysqlVersion = DB::selectOne("SELECT VERSION() AS version");
            $version = $mysqlVersion->version ?? '5.7';

            // Use information_schema index statistics
            $results = DB::select("
                SELECT
                    UPPER(s.TABLE_NAME) AS table_name,
                    s.INDEX_NAME AS index_name,
                    s.COLUMN_NAME AS column_name,
                    s.SEQ_IN_INDEX AS seq,
                    s.CARDINALITY AS cardinality,
                    s.NON_UNIQUE,
                    s.INDEX_TYPE,
                    t.TABLE_ROWS AS estimated_table_rows,
                    ROUND(t.DATA_LENGTH / 1024 / 1024, 2) AS data_size_mb,
                    ROUND(t.INDEX_LENGTH / 1024 / 1024, 2) AS table_total_index_size_mb -- sum of ALL indexes on this table
                FROM information_schema.STATISTICS s
                JOIN information_schema.TABLES t
                    ON t.TABLE_SCHEMA = s.TABLE_SCHEMA
                    AND t.TABLE_NAME = s.TABLE_NAME
                WHERE s.TABLE_SCHEMA = :schema
                  AND t.TABLE_SCHEMA = :schema2
                  AND s.INDEX_NAME IS NOT NULL
                ORDER BY s.TABLE_NAME, s.INDEX_NAME, s.SEQ_IN_INDEX
            ", ['schema' => $databaseName, 'schema2' => $databaseName]);

            // Group by index to get size per-index
            $perIndex = [];
            foreach ($results as $row) {
                $key = $row->table_name . '.' . $row->index_name;
                if (!isset($perIndex[$key])) {
                    $perIndex[$key] = [
                        'table_name'   => $row->table_name,
                        'index_name'   => $row->index_name,
                        'columns'      => [],
                        'index_type'   => $row->index_type,
                        'non_unique'   => (bool) $row->non_unique,
                        'cardinality'  => (int) $row->cardinality,
                        'est_rows'     => (int) $row->estimated_table_rows,
                        'data_size_mb' => (float) $row->data_size_mb,
                        'table_total_index_size_mb' => (float) $row->table_total_index_size_mb,
                        'columns_count'=> 0,
                    ];
                }
                $perIndex[$key]['columns'][] = $row->column_name;
                $perIndex[$key]['columns_count']++;
            }

            return array_values($perIndex);
        } catch (\Exception $e) {
            Log::warning('Index size analysis failed: ' . $e->getMessage());
            return [];
        }
    }

    /**
     * Generate human-readable recommendations based on analysis.
     */
    private function generateRecommendations(array $unusedIndexes, array $duplicates, array $fullTableScans): array
    {
        $recommendations = [];

        if (!empty($unusedIndexes)) {
            $totalUnused = count($unusedIndexes);
            $tablesAffected = count(array_unique(array_column($unusedIndexes, 'table_name')));
            $recommendations[] = [
                'severity' => 'warning',
                'message' => "Found {$totalUnused} unused indexes across {$tablesAffected} tables. " .
                    "Removing them speeds up writes and reduces storage. " .
                    "Review carefully before dropping — indexes may become used seasonally.",
                'action' => 'Review and consider DROP INDEX for zero-usage indexes',
                'affects' => array_slice(array_unique(array_column($unusedIndexes, 'index_name')), 0, 5),
            ];
        }

        if (!empty($duplicates)) {
            $recommendations[] = [
                'severity' => 'warning',
                'message' => 'Found ' . count($duplicates) . ' pairs of indexes that share the same leading column. ' .
                    'These may be redundant and could be merged.',
                'action' => 'Review overlapping indexes and consider merging or dropping',
                'affects' => array_slice(array_unique(array_column($duplicates, 'table_name')), 0, 5),
            ];
        }

        if (!empty($fullTableScans)) {
            $scanHeavy = array_filter($fullTableScans, fn ($s) => ($s['likely_full_scan'] ?? false));
            if (!empty($scanHeavy)) {
                $tables = array_slice(array_unique(array_column($scanHeavy, 'table_name')), 0, 5);
                $recommendations[] = [
                    'severity' => 'info',
                    'message' => count($scanHeavy) . ' tables show signs of frequent full table scans. ' .
                        'Consider adding indexes on columns used in WHERE/ORDER BY clauses.',
                    'action' => 'Review query patterns and add targeted indexes',
                    'affects' => $tables,
                ];
            }
        }

        if (empty($recommendations)) {
            $recommendations[] = [
                'severity' => 'info',
                'message' => 'No obvious index issues detected. Database index health appears good.',
                'action' => 'Continue monitoring',
                'affects' => [],
            ];
        }

        return $recommendations;
    }

    /**
     * Calculate the read/write usage ratio for display purposes.
     */
    private function calculateUsageRatio(object $row): string
    {
        $total = (int) $row->write_waits + (int) $row->read_waits;
        if ($total === 0) {
            return '0% (unused)';
        }
        $pct = round(((int) $row->read_waits / max($total, 1)) * 100, 1);
        return "{$pct}% reads / " . (100 - $pct) . "% writes";
    }
}
