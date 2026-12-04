<?php

namespace App\Providers;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Facades\Storage;

class DatabaseHealthServiceProvider extends ServiceProvider
{
    /**
     * Maximum number of connection retry attempts.
     */
    protected int $maxRetries = 5;

    /**
     * Delay between retries in milliseconds (exponential backoff).
     */
    protected int $baseDelay = 1000;

    /**
     * Register services.
     */
    public function register(): void
    {
        $this->app->singleton('app.health', function () {
            return $this;
        });
        
        $this->app->singleton('db.health', function () {
            return $this;
        });
    }

    /**
     * Bootstrap services.
     */
    public function boot(): void
    {
        // Do NOT test DB connection on every request - causes 15s delay when DB is down
        // Connection health is checked on-demand via health endpoint
    }

    /**
     * Test database connection (call on-demand, not on boot).
     */
    public function testConnection(): bool
    {
        try {
            DB::connection()->getPdo();
            DB::connection()->select('SELECT 1');
            return true;
        } catch (\Exception $e) {
            Log::warning("Database connection failed: {$e->getMessage()}");
            return false;
        }
    }

    /**
     * Check if database is connected.
     */
    public function isConnected(): bool
    {
        try {
            DB::connection()->getPdo();
            DB::connection()->select('SELECT 1');
            return true;
        } catch (\Exception $e) {
            return false;
        }
    }

    /**
     * Get database health status with details.
     */
    public function getHealthStatus(): array
    {
        $status = [
            'connected' => false,
            'connection' => config('database.default'),
            'host' => config('database.connections.' . config('database.default') . '.host'),
            'database' => config('database.connections.' . config('database.default') . '.database'),
            'error' => null,
            'timestamp' => now()->toIso8601String(),
        ];

        try {
            DB::connection()->getPdo();
            DB::connection()->select('SELECT 1');
            $status['connected'] = true;
            
            // Get additional metrics
            $status['tables_count'] = $this->getTablesCount();
            $status['metrics'] = [
                'uptime' => $this->getDatabaseUptime(),
                'version' => $this->getDatabaseVersion(),
            ];
        } catch (\Exception $e) {
            $status['error'] = $e->getMessage();
        }

        return $status;
    }

    /**
     * Get comprehensive application health status.
     */
    public function getHealth(): array
    {
        $startTime = microtime(true);
        
        // Check database
        $database = $this->getHealthStatus();
        
        // Check cache
        $cache = $this->checkCache();
        
        // Check queue
        $queue = $this->checkQueue();
        
        // Check storage
        $storage = $this->checkStorage();
        
        $responseTime = round((microtime(true) - $startTime) * 1000, 2);
        
        $allConnected = $database['connected'] && $cache['connected'];
        
        return [
            'status' => $allConnected ? 'ok' : 'degraded',
            'timestamp' => now()->toIso8601String(),
            'response_time_ms' => $responseTime,
            'services' => [
                'api' => 'running',
                'database' => $database['connected'] ? 'connected' : 'disconnected',
                'cache' => $cache['connected'] ? 'connected' : 'disconnected',
                'queue' => $queue['connected'] ? 'connected' : $queue['status'],
                'storage' => $storage['writable'] ? 'writable' : 'readonly',
            ],
            'database' => $database,
            'cache' => $cache,
            'queue' => $queue,
            'storage' => $storage,
        ];
    }

    /**
     * Check cache connectivity.
     */
    protected function checkCache(): array
    {
        $driver = config('cache.default');
        $result = [
            'connected' => false,
            'driver' => $driver,
        ];

        try {
            Cache::put('health_check', 'ok', 1);
            $result['connected'] = Cache::get('health_check') === 'ok';
            Cache::forget('health_check');
        } catch (\Exception $e) {
            $result['error'] = $e->getMessage();
        }

        return $result;
    }

    /**
     * Check queue connectivity.
     */
    protected function checkQueue(): array
    {
        $driver = config('queue.default');
        $result = [
            'connected' => false,
            'driver' => $driver,
            'status' => 'unknown',
        ];

        try {
            if ($driver === 'sync') {
                $result['connected'] = true;
                $result['status'] = 'sync';
            } elseif ($driver === 'redis' || $driver === 'database') {
                $size = Queue::size();
                $result['connected'] = true;
                $result['status'] = 'available';
                $result['size'] = $size;
            }
        } catch (\Exception $e) {
            $result['connected'] = false;
            $result['status'] = 'error';
            $result['error'] = $e->getMessage();
        }

        return $result;
    }

    /**
     * Check storage connectivity.
     */
    protected function checkStorage(): array
    {
        $result = [
            'writable' => false,
            'disk' => config('filesystems.default'),
        ];

        try {
            // Check if we can write to the default disk
            $testFile = 'health_check_' . time() . '.tmp';
            Storage::disk('local')->put($testFile, 'ok');
            $result['writable'] = Storage::disk('local')->exists($testFile);
            Storage::disk('local')->delete($testFile);
            
            // Check free disk space
            $freeSpace = disk_free_space(storage_path());
            if ($freeSpace !== false) {
                $result['free_space'] = $this->formatBytes($freeSpace);
                $result['free_space_bytes'] = $freeSpace;
            }
        } catch (\Exception $e) {
            $result['error'] = $e->getMessage();
        }

        return $result;
    }

    /**
     * Get count of database tables.
     */
    protected function getTablesCount(): ?int
    {
        try {
            $connection = config('database.default');
            $database = config('database.connections.' . $connection . '.database');
            
            if ($connection === 'mysql') {
                $result = DB::select("SHOW TABLES");
                return count($result);
            } elseif ($connection === 'pgsql') {
                $result = DB::select("SELECT tablename FROM pg_tables WHERE schemaname = 'public'");
                return count($result);
            } elseif ($connection === 'sqlite') {
                $result = DB::select("SELECT name FROM sqlite_master WHERE type='table'");
                return count($result);
            }
            
            return null;
        } catch (\Exception $e) {
            return null;
        }
    }

    /**
     * Get database uptime.
     */
    protected function getDatabaseUptime(): ?string
    {
        try {
            $connection = config('database.default');
            
            if ($connection === 'mysql') {
                $result = DB::select("SHOW STATUS LIKE 'Uptime'");
                if (!empty($result)) {
                    $seconds = (int) $result[0]->Value;
                    return $this->formatDuration($seconds);
                }
            } elseif ($connection === 'pgsql') {
                $result = DB::select("SELECT EXTRACT(EPOCH FROM (now() - pg_postmaster_start_time())) as uptime");
                if (!empty($result)) {
                    return $this->formatDuration((int) $result[0]->uptime);
                }
            }
            
            return null;
        } catch (\Exception $e) {
            return null;
        }
    }

    /**
     * Get database version.
     */
    protected function getDatabaseVersion(): ?string
    {
        try {
            $result = DB::select('SELECT version() as version');
            return $result[0]->version ?? null;
        } catch (\Exception $e) {
            return null;
        }
    }

    /**
     * Format duration in human readable format.
     */
    protected function formatDuration(int $seconds): string
    {
        $days = floor($seconds / 86400);
        $hours = floor(($seconds % 86400) / 3600);
        $minutes = floor(($seconds % 3600) / 60);
        $secs = $seconds % 60;

        $parts = [];
        if ($days > 0) $parts[] = "{$days}d";
        if ($hours > 0) $parts[] = "{$hours}h";
        if ($minutes > 0) $parts[] = "{$minutes}m";
        if ($secs > 0 || empty($parts)) $parts[] = "{$secs}s";

        return implode(' ', $parts);
    }

    /**
     * Format bytes to human readable size.
     */
    protected function formatBytes(int $bytes, int $precision = 2): string
    {
        $units = ['B', 'KB', 'MB', 'GB', 'TB'];
        $factor = floor((strlen((string) $bytes) - 1) / 3);
        return sprintf("%.{$precision}f", $bytes / (1024 ** $factor)) . ' ' . $units[$factor];
    }
}
