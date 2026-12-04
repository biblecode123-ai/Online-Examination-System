<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

class BackupDatabase extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'db:backup {--disk= : Filesystem disk to store backup (default: local)}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Create a database backup dump and optionally upload to cloud storage';

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $this->info('Starting database backup...');

        // Check if exec() is available and mysqldump is accessible
        if (!function_exists('exec')) {
            $this->error('The exec() function is disabled. Database backup requires exec() to run mysqldump.');
            $this->warn('Alternative: Use php artisan db:backup-via-db-connection for a PHP-based backup.');
            return Command::FAILURE;
        }

        // Quick check if mysqldump is available
        exec('which mysqldump 2>/dev/null || where mysqldump 2>nul', $whichOutput, $whichCode);
        if ($whichCode !== 0) {
            $this->warn('mysqldump binary not found in PATH. Attempting to proceed...');
            $this->warn('If the backup fails, install mysqldump or set DB_DUMP_BINARY_PATH in .env');
        }

        $disk = $this->option('disk') ?: config('backup.default_disk', 'local');
        $timestamp = now()->format('Y-m-d_H-i-s');
        $filename = "ofijan_backup_{$timestamp}.sql";
        $tempPath = storage_path("app/backups/{$filename}");

        try {
            // Ensure backup directory exists
            if (!is_dir(dirname($tempPath))) {
                mkdir(dirname($tempPath), 0755, true);
            }

            $connection = config('database.default');
            $dbConfig = config("database.connections.{$connection}");

            if (!$dbConfig) {
                $this->error("Database connection '{$connection}' not configured.");
                return Command::FAILURE;
            }

            $host = $dbConfig['host'] ?? '127.0.0.1';
            $port = $dbConfig['port'] ?? '3306';
            $database = $dbConfig['database'] ?? '';
            $username = $dbConfig['username'] ?? '';
            $password = $dbConfig['password'] ?? '';
            $dumpBinaryPath = env('DB_DUMP_BINARY_PATH', '');
            $mysqldump = $dumpBinaryPath ? rtrim($dumpBinaryPath, '/\\') . '/mysqldump' : 'mysqldump';

            // Build mysqldump command
            $command = sprintf(
                '%s --host=%s --port=%s --user=%s %s %s > %s 2>&1',
                escapeshellcmd($mysqldump),
                escapeshellarg($host),
                escapeshellarg($port),
                escapeshellarg($username),
                !empty($password) ? "--password=" . escapeshellarg($password) : '',
                escapeshellarg($database),
                escapeshellarg($tempPath)
            );

            $this->info("Running: mysqldump for database '{$database}'...");
            $output = [];
            $returnCode = 0;
            exec($command, $output, $returnCode);

            if ($returnCode !== 0) {
                $this->error('mysqldump failed with code: ' . $returnCode);
                if (!empty($output)) {
                    $this->error(implode("\n", $output));
                }
                return Command::FAILURE;
            }

            $fileSize = filesize($tempPath);
            $this->info("Backup created: {$filename} ({$this->formatBytes($fileSize)})");

            // Upload to configured disk if not local
            if ($disk !== 'local') {
                try {
                    $remotePath = "backups/{$filename}";
                    $stream = fopen($tempPath, 'r+');
                    Storage::disk($disk)->writeStream($remotePath, $stream);
                    fclose($stream);

                    $this->info("Backup uploaded to disk '{$disk}': {$remotePath}");
                } catch (\Exception $e) {
                    $this->warn("Failed to upload backup to '{$disk}': " . $e->getMessage());
                    $this->warn("Backup saved locally at: {$tempPath}");
                }
            }

            // Clean up old local backups (keep last 7 days)
            $this->cleanOldBackups(dirname($tempPath), 7);

            Log::info('Database backup completed', [
                'filename' => $filename,
                'size' => $fileSize,
                'disk' => $disk,
            ]);

            $this->info('Database backup completed successfully.');
            return Command::SUCCESS;
        } catch (\Exception $e) {
            $this->error('Database backup failed: ' . $e->getMessage());
            Log::error('Database backup failed', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);

            return Command::FAILURE;
        }
    }

    /**
     * Clean up backup files older than the specified number of days.
     */
    protected function cleanOldBackups(string $directory, int $keepDays): void
    {
        if (!is_dir($directory)) {
            return;
        }

        $cutoff = now()->subDays($keepDays)->timestamp;
        $deleted = 0;

        foreach (glob($directory . '/*.sql') as $file) {
            if (filemtime($file) < $cutoff) {
                unlink($file);
                $deleted++;
            }
        }

        if ($deleted > 0) {
            $this->info("Cleaned {$deleted} old backup file(s).");
        }
    }

    /**
     * Format bytes into human-readable size.
     */
    protected function formatBytes(int $bytes, int $precision = 2): string
    {
        $units = ['B', 'KB', 'MB', 'GB', 'TB'];
        $bytes = max($bytes, 0);
        $pow = floor(($bytes ? log($bytes) : 0) / log(1024));
        $pow = min($pow, count($units) - 1);
        $bytes /= pow(1024, $pow);

        return round($bytes, $precision) . ' ' . $units[$pow];
    }
}
