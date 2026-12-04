<?php

namespace App\Http\Controllers\Api\V1\AIImport;

use App\Http\Controllers\Api\V1\BaseController;
use App\Http\Requests\V1\AIImport\UploadDocumentRequest;
use App\Jobs\ProcessChunkJob;
use App\Jobs\ProcessDocumentJob;
use App\Models\Chapter;
use App\Models\Course;
use App\Models\DocumentChunk;
use App\Models\QuestionImportItem;
use App\Models\SourceDocument;
use App\Models\SubTopic;
use App\Models\Topic;
use App\Services\AIImport\AIImportService;
use App\Services\AIImport\QuestionImportSeeder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class AIImportController extends BaseController
{
    public function upload(UploadDocumentRequest $request): JsonResponse
    {
        try {
            $file = $request->file('file');

            if (!$file || !$file->isValid()) {
                return $this->errorResponse('File upload failed. Please try again.', 422);
            }

            $disk = Storage::disk('public');
            $dir = 'ai-import';
            if (!$disk->exists($dir)) {
                $disk->makeDirectory($dir);
            }

            $filename = Str::uuid() . '.' . $file->getClientOriginalExtension();
            $filePath = $file->storeAs($dir, $filename, 'public');

            $document = SourceDocument::create([
                'filename' => $filename,
                'original_name' => $file->getClientOriginalName(),
                'mime_type' => $file->getMimeType(),
                'size' => $file->getSize(),
                'storage_path' => $filePath,
                'uploaded_by' => Auth::id(),
                'status' => 'uploaded',
                'import_mode' => $request->input('import_mode', 'extraction'),
                'language' => $request->input('language', 'en'),
                'settings' => array_filter([
                    'question_type' => $request->input('question_type'),
                    'difficulty' => $request->input('difficulty'),
                    'bloom_level' => $request->input('bloom_level'),
                    'department' => $request->input('department'),
                    'course' => $request->input('course'),
                    'chapter' => $request->input('chapter'),
                    'topic' => $request->input('topic'),
                ]),
            ]);

            if ($request->has('exam_id')) {
                $document->update(['settings' => array_merge($document->settings ?? [], ['exam_id' => $request->input('exam_id')])]);
            }

            ProcessDocumentJob::dispatch($document->id);

            return $this->createdResponse($document, 'Document uploaded successfully. Processing started.');
        } catch (\Throwable $e) {
            Log::error('AI Import upload failed: ' . $e->getMessage(), [
                'exception' => $e,
                'request_url' => $request->fullUrl(),
            ]);
            return $this->serverErrorResponse(
                config('app.debug') ? 'Upload failed: ' . $e->getMessage() : 'Failed to upload document'
            );
        }
    }

    public function index(Request $request): JsonResponse
    {
        try {
            $query = SourceDocument::with('uploader')
                ->where('uploaded_by', Auth::id())
                ->latest();

            if ($request->has('status')) {
                $query->where('status', $request->status);
            }

            if ($request->has('search')) {
                $search = $request->search;
                $query->where(function ($q) use ($search) {
                    $q->where('original_name', 'like', "%{$search}%")
                      ->orWhere('status', 'like', "%{$search}%");
                });
            }

            $documents = $query->paginate($request->input('per_page', 15));

            return $this->paginatedResponse($documents, 'Documents retrieved successfully');
        } catch (\Throwable $e) {
            return $this->serverErrorResponse('Failed to retrieve documents', $e);
        }
    }

    public function show(int $id): JsonResponse
    {
        try {
            $document = SourceDocument::with(['uploader', 'chunks'])
                ->findOrFail($id);

            $data = $document->toArray();
            $data['progress'] = $document->progress;
            $data['size_formatted'] = $document->size_formatted;

            return $this->successResponse($data, 'Document retrieved successfully');
        } catch (\Throwable $e) {
            return $this->notFoundResponse('Document not found');
        }
    }

    public function process(int $id): JsonResponse
    {
        try {
            $document = SourceDocument::findOrFail($id);

            if (in_array($document->status, ['imported'])) {
                return $this->errorResponse('This document has already been imported.', 400);
            }

            if ($document->status === 'extracted' || $document->status === 'processing') {
                $chunks = $document->chunks()->where('status', 'pending')->get();
                foreach ($chunks as $chunk) {
                    ProcessChunkJob::dispatch($chunk->id);
                }
                $document->update(['status' => 'processing']);
                return $this->successResponse($document, 'Processing resumed.');
            }

            ProcessDocumentJob::dispatch($document->id);
            return $this->successResponse($document, 'Processing started.');
        } catch (\Throwable $e) {
            return $this->serverErrorResponse('Failed to process document', $e);
        }
    }

    public function preview(int $id): JsonResponse
    {
        try {
            $document = SourceDocument::findOrFail($id);

            $service = new AIImportService();
            $preview = $service->getPreviewData($document);

            return $this->successResponse($preview, 'Preview generated successfully');
        } catch (\Throwable $e) {
            return $this->serverErrorResponse('Failed to generate preview', $e);
        }
    }

    public function import(int $id, Request $request): JsonResponse
    {
        try {
            $document = SourceDocument::findOrFail($id);

            if ($document->status === 'imported') {
                return $this->errorResponse('This document has already been imported.', 400);
            }

            if (!in_array($document->status, ['processed', 'failed'])) {
                return $this->errorResponse('Document must be processed before importing.', 400);
            }

            $examId = $request->input('exam_id') ?? ($document->settings['exam_id'] ?? null);

            $service = new AIImportService();
            $result = $service->importValidatedQuestions($document, $examId);

            return $this->successResponse(array_merge($result, [
                'document' => $document->fresh(),
            ]), "Successfully imported {$result['imported']} questions");
        } catch (\Throwable $e) {
            Log::error("Import failed for document {$id}: " . $e->getMessage());
            return $this->serverErrorResponse('Failed to import questions', $e);
        }
    }

    public function retry(int $id): JsonResponse
    {
        try {
            $document = SourceDocument::findOrFail($id);

            $failedChunks = $document->chunks()->where('status', 'failed')->get();
            foreach ($failedChunks as $chunk) {
                $chunk->update(['status' => 'pending', 'retry_count' => 0, 'error' => null]);
                ProcessChunkJob::dispatch($chunk->id);
            }

            $document->update(['status' => 'processing']);
            return $this->successResponse($document, "Retrying {$failedChunks->count()} failed chunks");
        } catch (\Throwable $e) {
            return $this->serverErrorResponse('Failed to retry processing', $e);
        }
    }

    public function destroy(int $id): JsonResponse
    {
        try {
            $document = SourceDocument::findOrFail($id);

            if ($document->storage_path) {
                Storage::disk('public')->delete($document->storage_path);
            }

            $document->delete();

            return $this->noContentResponse('Document deleted successfully');
        } catch (\Throwable $e) {
            return $this->serverErrorResponse('Failed to delete document', $e);
        }
    }

    /**
     * GET /ai-import/{id}/items — paginated extracted questions with filters.
     */
    public function items(int $id, Request $request): JsonResponse
    {
        try {
            $document = SourceDocument::findOrFail($id);

            $query = QuestionImportItem::where('document_id', $document->id)
                ->orderBy('source_page')
                ->orderBy('source_question_number')
                ->orderBy('id');

            if ($status = $request->input('validation_status')) {
                $query->where('validation_status', $status);
            }
            if ($status = $request->input('review_status')) {
                $query->where('review_status', $status);
            }
            if ($status = $request->input('import_status')) {
                $query->where('import_status', $status);
            }
            if ($status = $request->input('duplicate_status')) {
                $query->where('duplicate_status', $status);
            }
            if ($page = $request->input('source_page')) {
                $query->where('source_page', (int) $page);
            }
            if ($search = trim((string) $request->input('q'))) {
                $query->where('question_text', 'like', "%{$search}%");
            }
            // Convenience filters for the review workflow
            if ($missing = $request->input('missing')) {
                match ($missing) {
                    'answer' => $query->whereNull('answer_source'),
                    'explanation' => $query->whereNull('explanation'),
                    'metadata' => $query->where('mapping_status', 'needs_review'),
                    default => null,
                };
            }

            $items = $query->paginate($request->input('per_page', 20));

            // Review-workflow counters for the whole document (cheap grouped counts)
            $base = QuestionImportItem::where('document_id', $document->id);
            $stats = [
                'total' => (clone $base)->count(),
                'valid' => (clone $base)->where('validation_status', 'valid')->count(),
                'needs_review' => (clone $base)->where('validation_status', 'needs_review')->count(),
                'invalid' => (clone $base)->where('validation_status', 'invalid')->count(),
                'duplicates' => (clone $base)->where('duplicate_status', 'duplicate')->count(),
                'pending' => (clone $base)->where('review_status', 'pending')->count(),
                'approved' => (clone $base)->where('review_status', 'approved')->count(),
                'rejected' => (clone $base)->where('review_status', 'rejected')->count(),
                'imported' => (clone $base)->where('import_status', 'imported')->count(),
                'missing_answer' => (clone $base)->whereNull('answer_source')->count(),
                'missing_explanation' => (clone $base)->whereNull('explanation')->count(),
            ];
            return response()->json([
                'success' => true,
                'message' => 'Import items retrieved',
                'data' => $items->items(),
                'stats' => $stats,
                'meta' => [
                    'version' => 'v1',
                    'pagination' => [
                        'current_page' => $items->currentPage(),
                        'per_page' => $items->perPage(),
                        'total' => $items->total(),
                        'last_page' => $items->lastPage(),
                    ],
                ],
            ]);
        } catch (\Illuminate\Database\Eloquent\ModelNotFoundException $e) {
            return $this->notFoundResponse('Document not found');
        } catch (\Throwable $e) {
            return $this->serverErrorResponse('Failed to retrieve import items', $e);
        }
    }

    /**
     * PATCH /ai-import/items/{itemId} — admin corrections to any field.
     */
    public function updateItem(int $itemId, Request $request): JsonResponse
    {
        try {
            $item = QuestionImportItem::findOrFail($itemId);

            $data = $request->validate([
                'question_text' => 'sometimes|nullable|string|max:5000',
                'options' => 'sometimes|nullable|array|max:8',
                'options.*.text' => 'required|string|max:2000',
                'options.*.is_correct' => 'required|boolean',
                'explanation' => 'sometimes|nullable|string|max:10000',
                'question_type' => 'sometimes|in:multiple_choice,true_false,essay,blank,matching',
                'difficulty' => 'sometimes|nullable|in:easy,medium,hard',
                'bloom_level' => 'sometimes|nullable|in:remember,understand,apply,analyze,evaluate,create',
                'course_id' => 'sometimes|nullable|integer|exists:courses,id',
                'chapter_id' => 'sometimes|nullable|integer|exists:chapters,id',
                'topic_id' => 'sometimes|nullable|integer|exists:topics,id',
                'sub_topic_id' => 'sometimes|nullable|integer|exists:sub_topics,id',
            ]);

            if (array_key_exists('options', $data)) {
                $data['answer_source'] = collect($data['options'] ?? [])->contains(fn ($o) => !empty($o['is_correct']))
                    ? 'manual'
                    : null;
            }
            if (array_key_exists('explanation', $data) && $data['explanation'] !== null) {
                $data['explanation_source'] = 'manual';
            }
            if (isset($data['course_id']) || isset($data['chapter_id']) || isset($data['topic_id']) || isset($data['sub_topic_id'])) {
                $data['mapping_status'] = 'partial'; // recomputed on approve
            }

            $item->update($data);

            return $this->successResponse($item->fresh(), 'Item updated');
        } catch (\Throwable $e) {
            return $this->serverErrorResponse('Failed to update item', $e);
        }
    }

    /**
     * POST /ai-import/items/{itemId}/approve — validates, then approves.
     */
    public function approveItem(int $itemId): JsonResponse
    {
        try {
            $item = QuestionImportItem::findOrFail($itemId);
            $errors = $this->itemApprovalErrors($item);

            if (!empty($errors)) {
                return $this->errorResponse('Cannot approve: ' . implode('; ', $errors), 422);
            }

            $item->update([
                'review_status' => 'approved',
                'validation_status' => 'valid',
                'validation_errors' => null,
                'mapping_status' => ($item->course_id || $item->chapter_id || $item->topic_id || $item->sub_topic_id) ? 'complete' : 'needs_review',
            ]);

            return $this->successResponse($item->fresh(), 'Question approved');
        } catch (\Throwable $e) {
            return $this->serverErrorResponse('Failed to approve item', $e);
        }
    }

    /**
     * POST /ai-import/items/{itemId}/reject
     */
    public function rejectItem(int $itemId): JsonResponse
    {
        try {
            $item = QuestionImportItem::findOrFail($itemId);
            $item->update(['review_status' => 'rejected']);
            return $this->successResponse($item->fresh(), 'Question rejected');
        } catch (\Throwable $e) {
            return $this->serverErrorResponse('Failed to reject item', $e);
        }
    }

    /**
     * POST /ai-import/{id}/items/bulk-approve — approves every pending item
     * that passes validation (or a specific id list).
     */
    public function bulkApproveItems(int $id, Request $request): JsonResponse
    {
        try {
            $document = SourceDocument::findOrFail($id);

            $query = QuestionImportItem::where('document_id', $document->id)
                ->where('review_status', 'pending');

            if ($request->filled('ids')) {
                $query->whereIn('id', (array) $request->input('ids'));
            }
            if ($request->boolean('valid_only', true)) {
                $query->where('validation_status', 'valid');
            }

            $approved = 0;
            $skipped = 0;
            $query->chunkById(200, function ($items) use (&$approved, &$skipped) {
                foreach ($items as $item) {
                    $errors = $this->itemApprovalErrors($item);
                    if (empty($errors)) {
                        $item->update([
                            'review_status' => 'approved',
                            'validation_status' => 'valid',
                            'validation_errors' => null,
                            'mapping_status' => ($item->course_id || $item->chapter_id || $item->topic_id || $item->sub_topic_id) ? 'complete' : 'needs_review',
                        ]);
                        $approved++;
                    } else {
                        $skipped++;
                    }
                }
            });

            return $this->successResponse(
                ['approved' => $approved, 'skipped' => $skipped],
                "Approved {$approved} questions"
            );
        } catch (\Throwable $e) {
            return $this->serverErrorResponse('Bulk approval failed', $e);
        }
    }

    /**
     * POST /ai-import/{id}/import — seeds APPROVED items into the bank.
     * Body: { item_ids?: int[], duplicate_actions?: {[id]: 'skip'|'import'|'replace'}, exam_id?: int }
     */
    public function importApproved(int $id, Request $request): JsonResponse
    {
        try {
            $document = SourceDocument::findOrFail($id);

            if ($document->status === 'imported' && !$request->boolean('force')) {
                return $this->errorResponse('This document has already been imported.', 400);
            }

            $examId = $request->input('exam_id') ?? ($document->settings['exam_id'] ?? null);
            if ($examId !== null && !\App\Models\Exam::whereKey($examId)->exists()) {
                return $this->errorResponse('Selected exam does not exist.', 422);
            }

            $seeder = new QuestionImportSeeder();
            $result = $seeder->importApproved(
                $document,
                $request->filled('item_ids') ? array_map('intval', (array) $request->input('item_ids')) : null,
                (array) $request->input('duplicate_actions', []),
                $examId !== null ? (int) $examId : null,
            );

            $document->update(['status' => 'imported']);

            return $this->successResponse(array_merge($result, [
                'document' => $document->fresh(),
            ]), "Imported {$result['imported']} questions");
        } catch (\Throwable $e) {
            Log::error("Approved-import failed for document {$id}: " . $e->getMessage());
            return $this->serverErrorResponse('Failed to import questions', $e);
        }
    }

    /**
     * Shared approval gate for single and bulk approve.
     *
     * @return string[] human-readable blocking errors
     */
    private function itemApprovalErrors(QuestionImportItem $item): array
    {
        $errors = [];
        if (trim((string) $item->question_text) === '') {
            $errors[] = 'question text is empty';
        }
        $options = collect($item->options ?? []);
        if ($item->question_type !== 'essay') {
            if ($options->count() < 2) {
                $errors[] = 'fewer than 2 options';
            } elseif (!$options->contains(fn ($o) => !empty($o['is_correct']))) {
                $errors[] = 'no correct option selected';
            }
        }
        return $errors;
    }

    public function history(Request $request): JsonResponse
    {
        try {
            $query = SourceDocument::with('uploader')
                ->whereIn('status', ['imported', 'processed'])
                ->latest();

            if ($request->has('search')) {
                $search = $request->search;
                $query->where('original_name', 'like', "%{$search}%");
            }

            $documents = $query->paginate($request->input('per_page', 20));

            return $this->paginatedResponse($documents, 'Import history retrieved');
        } catch (\Throwable $e) {
            return $this->serverErrorResponse('Failed to retrieve history', $e);
        }
    }
}
