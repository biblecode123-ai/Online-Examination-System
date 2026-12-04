<?php

namespace App\Console\Commands;

use App\Models\StudyMaterial;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

/**
 * Move short-note files from the PUBLIC disk to PRIVATE storage.
 *
 * Protected documents must not be reachable through publicly accessible
 * /storage URLs — only the authorized /short-notes/{id}/stream endpoint
 * should ever serve them. New uploads already land on the private disk;
 * this command migrates the legacy files in place (same relative path, so
 * no database changes are needed). Idempotent: files already private, or
 * missing files, are skipped.
 */
class PrivatizeShortNoteFiles extends Command
{
    protected $signature = 'study-materials:privatize {--dry-run : Report what would move without touching files}';

    protected $description = 'Move short-note files from the public disk to private storage so they are never publicly accessible';

    public function handle(): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $public = Storage::disk('public');
        $private = Storage::disk('local');

        $moved = 0;
        $skipped = 0;
        $missing = 0;

        StudyMaterial::query()
            ->where('type', 'short_note')
            ->whereNotNull('file_path')
            ->where('file_path', '!=', '')
            ->orderBy('id')
            ->chunkById(200, function ($materials) use ($public, $private, $dryRun, &$moved, &$skipped, &$missing) {
                foreach ($materials as $material) {
                    $path = $material->file_path;

                    if ($private->exists($path)) {
                        // Already private — drop a leftover public copy if one exists.
                        if (! $dryRun && $public->exists($path)) {
                            $public->delete($path);
                        }
                        $skipped++;
                        continue;
                    }

                    if (! $public->exists($path)) {
                        $missing++;
                        continue;
                    }

                    if ($dryRun) {
                        $this->line("[dry-run] would move: {$path}");
                        $moved++;
                        continue;
                    }

                    // Stream copy to the private disk, verify, then delete the
                    // public copy — a failure at any step keeps the file
                    // readable through the stream fallback.
                    $private->put($path, $public->read($path));

                    if (! $private->exists($path)) {
                        $this->warn("FAILED to copy, keeping public copy: {$path}");
                        continue;
                    }

                    $public->delete($path);
                    $moved++;
                }
            });

        $this->info(sprintf(
            '%sshort-note files: %d moved to private storage, %d already private, %d missing.',
            $dryRun ? '[dry-run] ' : '',
            $moved,
            $skipped,
            $missing
        ));

        return self::SUCCESS;
    }
}
