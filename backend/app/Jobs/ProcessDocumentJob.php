<?php

namespace App\Jobs;

use App\Models\SourceDocument;
use App\Services\AIImport\DocumentExtractionService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

class ProcessDocumentJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 2;
    public int $timeout = 600;

    public function __construct(public int $documentId) {}

    public function handle(): void
    {
        $document = SourceDocument::findOrFail($this->documentId);

        if ($document->status === 'imported') return;

        $document->update([
            'status' => 'extracting',
            'processing_started_at' => now(),
        ]);

        try {
            $extractionService = new DocumentExtractionService();
            $result = $extractionService->extract($document->storage_path, $document->mime_type);

            $document->update([
                'status' => 'extracted',
                'total_pages' => $result['total_pages'],
            ]);

            $chunkSize = (int) (config('services.ai_import.chunk_size', 5000));
            $textChunks = $extractionService->chunkText($result['full_text'], $chunkSize);

            foreach ($textChunks as $index => $chunkText) {
                $startPage = null;
                $endPage = null;

                if (!empty($result['page_texts'])) {
                    $pageKeys = array_keys($result['page_texts']);
                    $startPage = $pageKeys[$index] ?? null;
                    $endPage = $pageKeys[$index] ?? null;
                }

                SourceDocument::where('id', $this->documentId)->update(['total_chunks' => $index + 1]);

                \App\Models\DocumentChunk::create([
                    'document_id' => $this->documentId,
                    'chunk_number' => $index + 1,
                    'start_page' => $startPage,
                    'end_page' => $endPage,
                    'text' => $chunkText,
                    'status' => 'pending',
                ]);
            }

            $document->update(['status' => 'processing']);

            Log::info("Document {$this->documentId} extracted: {$result['total_pages']} pages, " . count($textChunks) . " chunks");
        } catch (\Throwable $e) {
            Log::error("Document extraction failed for {$this->documentId}: " . $e->getMessage());
            $document->update([
                'status' => 'failed',
                'errors' => array_merge($document->errors ?? [], [$e->getMessage()]),
                'processing_finished_at' => now(),
            ]);
            throw $e;
        }
    }
}
