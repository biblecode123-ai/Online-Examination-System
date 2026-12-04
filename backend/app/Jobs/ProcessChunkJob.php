<?php

namespace App\Jobs;

use App\Models\DocumentChunk;
use App\Services\AIImport\QuestionImportPipeline;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

class ProcessChunkJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;
    public int $timeout = 300;
    public int $backoff = 30;

    public function __construct(public int $chunkId) {}

    public function handle(): void
    {
        $chunk = DocumentChunk::findOrFail($this->chunkId);

        if ($chunk->status === 'completed') return;

        $service = app(QuestionImportPipeline::class);
        $service->processChunk($chunk);

        $document = $chunk->document;
        $pendingChunks = $document->chunks()->where('status', 'pending')->count();
        $failedChunks = $document->chunks()->where('status', 'failed')->count();

        if ($pendingChunks === 0) {
            $document->update([
                'status' => $failedChunks > 0 ? 'failed' : 'processed',
                'processing_finished_at' => now(),
                'processing_time' => $document->processing_started_at
                    ? now()->diffInSeconds($document->processing_started_at)
                    : 0,
                'questions_found' => $document->chunks()->sum('questions_generated'),
                'errors_count' => $failedChunks,
            ]);
        }

        Log::info("Chunk {$this->chunkId} processed. Document {$document->id}: {$pendingChunks} pending, {$failedChunks} failed");
    }

    public function failed(\Throwable $exception): void
    {
        Log::error("Chunk {$this->chunkId} permanently failed: " . $exception->getMessage());

        $chunk = DocumentChunk::find($this->chunkId);
        if ($chunk) {
            $chunk->update([
                'status' => 'failed',
                'error' => $exception->getMessage(),
            ]);
        }
    }
}
