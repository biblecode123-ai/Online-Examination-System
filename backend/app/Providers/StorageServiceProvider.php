<?php

namespace App\Providers;

use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\ServiceProvider;

class StorageServiceProvider extends ServiceProvider
{
    /**
     * Bootstrap storage services.
     *
     * On serverless deployments (AWS Lambda / Laravel Vapor), the default
     * `public` filesystem disk points to storage_path('app/public') which
     * resolves to /var/task/storage/app/public — a read-only filesystem.
     *
     * This provider tests writability at boot and, if the public disk is
     * unavailable, redirects it to /tmp/public/ (the only writable directory
     * on Lambda). All code paths that use Storage::disk('public') — including
     * AI import uploads, document extraction, and file deletion — work
     * without modification.
     */
    public function boot(): void
    {
        // Only run when the public disk is configured as 'local' driver
        $publicConfig = config('filesystems.disks.public');
        if (($publicConfig['driver'] ?? '') !== 'local') {
            return; // S3 or another cloud driver — assume writable
        }

        // Test if the public disk is writable
        try {
            $testPath = '_storage_writable_test_' . uniqid();
            Storage::disk('public')->put($testPath, '1');
            Storage::disk('public')->delete($testPath);
            return; // Disk is writable — no override needed
        } catch (\Exception $e) {
            // Disk not writable — will override below
        }

        // Redirect public disk to /tmp/public/ (writable on Lambda)
        $tmpRoot = sys_get_temp_dir() . '/public';
        $this->ensureDirectoryExists($tmpRoot);

        config(['filesystems.disks.public' => [
            'driver' => 'local',
            'root' => $tmpRoot,
            'url' => $publicConfig['url'] ?? '/storage',
            'visibility' => 'public',
            'throw' => false,
        ]]);

        Log::warning('Storage: public disk overridden to ' . $tmpRoot . ' (read-only environment detected)');
    }

    /**
     * Ensure a directory exists, creating it recursively if needed.
     */
    private function ensureDirectoryExists(string $path): void
    {
        if (!is_dir($path)) {
            @mkdir($path, 0755, true);
        }
    }
}
