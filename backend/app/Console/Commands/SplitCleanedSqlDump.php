<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

class SplitCleanedSqlDump extends Command
{
    /**
     * Generate per-table INSERT-only .sql files from a big phpMyAdmin dump.
     *
     * Default output matches the existing seeder convention:
     *   database/sql_splits/clean/{table}.sql
     */
    protected $signature = 'legacy:split-cleaned-sql
        {--sql=ofijan (2)_cleaned.sql : Path to the cleaned dump (relative to project root)}
        {--out=database/sql_splits/clean : Output directory (relative to project root)}
        {--append : Append to existing files instead of truncating}';

    protected $description = 'Split cleaned SQL dump into per-table INSERT files (INSERT/REPLACE only)';

    public function handle(): int
    {
        $sqlPath = base_path($this->option('sql'));
        if (!is_file($sqlPath)) {
            $this->error('SQL file not found: '.$sqlPath);
            return self::FAILURE;
        }

        $outDir = base_path($this->option('out'));
        if (!is_dir($outDir)) {
            File::makeDirectory($outDir, 0755, true);
        }

        $append = (bool) $this->option('append');

        $this->info('Splitting dump (streaming)...');
        $this->line('  Source: '.$sqlPath);
        $this->line('  Output: '.$outDir);
        $this->line('  Mode:   '.($append ? 'append' : 'truncate'));

        $handle = fopen($sqlPath, 'rb');
        if (!$handle) {
            $this->error('Cannot open SQL file for reading.');
            return self::FAILURE;
        }

        // Track open output handles per table for performance.
        $outHandles = [];
        $openedTables = [];

        $stmt = '';
        $inString = false;
        $stringChar = '';
        $escaped = false;

        $total = 0;
        $written = 0;
        $skipped = 0;
        $byTable = [];

        try {
            while (($chunk = fgets($handle)) !== false) {
                $line = rtrim($chunk, "\r\n");

                // Skip fast noise only when not in the middle of a statement buffer.
                $trim = ltrim($line);
                if (
                    $stmt === ''
                    && ($trim === '' || str_starts_with($trim, '--') || str_starts_with($trim, '/*') || str_starts_with($trim, '/*!'))
                ) {
                    continue;
                }

                $stmt .= ($stmt === '' ? '' : "\n").$line;

                $len = strlen($line);
                for ($i = 0; $i < $len; $i++) {
                    $ch = $line[$i];

                    if ($escaped) {
                        $escaped = false;
                        continue;
                    }

                    if ($inString) {
                        if ($ch === '\\') {
                            $escaped = true;
                            continue;
                        }
                        if ($ch === $stringChar) {
                            $inString = false;
                            $stringChar = '';
                        }
                        continue;
                    }

                    if ($ch === "'" || $ch === '"') {
                        $inString = true;
                        $stringChar = $ch;
                        continue;
                    }

                    if ($ch !== ';') {
                        continue;
                    }

                    // End-of-statement reached.
                    $candidate = trim($stmt);
                    $stmt = '';
                    $total++;

                    if ($candidate === '') {
                        continue;
                    }

                    $upper = strtoupper(ltrim($candidate));
                    if (!str_starts_with($upper, 'INSERT INTO ') && !str_starts_with($upper, 'REPLACE INTO ')) {
                        $skipped++;
                        continue;
                    }

                    // Extract table name: INSERT INTO `table` ...
                    if (!preg_match('/^(?:INSERT|REPLACE)\s+INTO\s+`?([a-zA-Z0-9_]+)`?/i', $candidate, $m)) {
                        $skipped++;
                        continue;
                    }

                    $table = $m[1];
                    $outPath = $outDir.DIRECTORY_SEPARATOR.$table.'.sql';

                    if (!isset($outHandles[$table])) {
                        $mode = $append ? 'ab' : 'wb';
                        $fh = fopen($outPath, $mode);
                        if (!$fh) {
                            $this->warn('Cannot write file: '.$outPath);
                            $skipped++;
                            continue;
                        }
                        $outHandles[$table] = $fh;

                        if (!$append) {
                            $header = "-- Split from: ".basename($sqlPath).PHP_EOL;
                            $header .= "-- Table: `{$table}`".PHP_EOL.PHP_EOL;
                            fwrite($fh, $header);
                        } elseif (!isset($openedTables[$table])) {
                            // Avoid re-opening header spam on append mode.
                            $openedTables[$table] = true;
                        }
                    }

                    fwrite($outHandles[$table], $candidate.';'.PHP_EOL);
                    $written++;
                    $byTable[$table] = ($byTable[$table] ?? 0) + 1;

                    if ($written % 500 === 0) {
                        $this->info("Written $written statements...");
                    }

                    // Reset string parsing state at statement boundary.
                    $inString = false;
                    $stringChar = '';
                    $escaped = false;
                }
            }
        } finally {
            fclose($handle);
            foreach ($outHandles as $fh) {
                fclose($fh);
            }
        }

        if (trim($stmt) !== '') {
            $this->warn('Dump ended with a partial statement; it was ignored.');
        }

        ksort($byTable);
        $this->info('Split completed.');
        $this->line("  Total statements seen: $total");
        $this->line("  Written (INSERT/REPLACE): $written");
        $this->line("  Skipped: $skipped");
        $this->line('  Tables written: '.count($byTable));

        return self::SUCCESS;
    }
}

