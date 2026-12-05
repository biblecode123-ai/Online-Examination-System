<?php

namespace App\Http\Controllers\Api\V1\Teacher;

use App\Http\Controllers\Api\V1\BaseController;
use App\Models\BlankAnswer;
use App\Models\DocxImport;
use App\Models\DocxImportQuestion;
use App\Models\Exam;
use App\Models\ExamCategory;
use App\Models\ExamSection;
use App\Models\MatchingPair;
use App\Models\Passage;
use App\Models\Question;
use App\Models\QuestionOption;
use App\Models\Topic;
use App\Models\User;
use App\Services\DocxImport\DocxQuestionExtractorService;
use App\Services\RealExam\RealExamService;
use App\Support\ExamLifecycle;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Reviewable Word (.docx) question import for the teacher real-exam workflow.
 *
 * Contract (mirrors the frontend docxImportApi):
 *   POST   /v1/teacher/real-exams/{exam}/docx-imports
 *   GET    /v1/teacher/real-exams/{exam}/docx-imports
 *   GET    /v1/teacher/docx-imports/template
 *   GET    /v1/teacher/docx-imports/{import}
 *   POST   /v1/teacher/docx-imports/{import}/extract
 *   PATCH  /v1/teacher/docx-imports/{import}/questions/{draft}
 *   POST   /v1/teacher/docx-imports/{import}/questions/{draft}/skip
 *   POST   /v1/teacher/docx-imports/{import}/questions/{draft}/restore
 *   POST   /v1/teacher/docx-imports/{import}/import
 *   DELETE /v1/teacher/docx-imports/{import}
 *
 * Extraction never writes questions. Drafts stay editable until "import", which
 * creates real questions and attaches them to the exam's question bank.
 */
class TeacherDocxImportController extends BaseController
{
    private const MAX_BYTES = 20480; // KB

    public function __construct(private DocxQuestionExtractorService $extractor)
    {
    }

    /* ── upload / list ───────────────────────────────────────── */

    public function store(Request $request, int $examId): JsonResponse
    {
        $exam = $this->findGovernedExam($request, $examId);
        if (!$exam) {
            return $this->notFound();
        }
        if ($guard = $this->assertNotStarted($exam)) {
            return $guard;
        }

        $request->validate([
            'file' => 'required|file|mimes:docx|max:' . self::MAX_BYTES,
            'force' => 'nullable|boolean',
            'create_sections' => 'nullable|boolean',
            'topic_id' => 'nullable|integer|exists:topics,id',
        ], [
            'file.mimes' => 'Upload a valid Word .docx document.',
            'file.max' => 'The document may not exceed 20 MB.',
        ]);

        $file = $request->file('file');
        $force = $request->boolean('force');
        $fileHash = $this->hashUploadedFile($file);
        $duplicateUpload = $fileHash ? $this->findDuplicateUpload($exam->id, $fileHash) : null;

        if ($duplicateUpload && ! $force) {
            return $this->errorResponse(
                sprintf(
                    'This file was already uploaded for this examination on %s as "%s". Confirm the repeat upload before extracting it again.',
                    optional($duplicateUpload->created_at)->toDayDateTimeString() ?: 'an earlier date',
                    $duplicateUpload->original_filename
                ),
                409,
                [
                    'code' => ['duplicate_upload'],
                    'import_id' => [(string) $duplicateUpload->id],
                    'original_filename' => [$duplicateUpload->original_filename],
                ]
            );
        }

        $path = $file->storeAs(
            'docx-imports/' . $exam->id,
            uniqid('import_', true) . '.docx',
            'local'
        );

        if (! $path) {
            return $this->errorResponse('The upload could not be stored.', 500);
        }

        $import = DocxImport::create([
            'exam_id' => $exam->id,
            'uploaded_by' => $request->user()->id,
            'original_filename' => $file->getClientOriginalName() ?: 'questions.docx',
            'size' => (int) $file->getSize(),
            'storage_path' => $path,
            'status' => 'uploaded',
            'settings' => [
                'force' => $force,
                'file_hash' => $fileHash,
                'repeat_upload' => $duplicateUpload !== null,
                'create_sections' => $request->boolean('create_sections'),
                'topic_id' => $request->integer('topic_id') ?: null,
            ],
        ]);

        $this->extractInto($import);

        return $this->createdResponse(
            $this->importPayload($import->fresh(), true),
            $import->fresh()->status === 'failed'
                ? 'The document was uploaded but could not be read.'
                : ($duplicateUpload
                    ? 'Repeat upload extracted. Questions already in the exam are flagged as duplicates.'
                    : 'Document extracted. Review the drafts before importing.')
        );
    }

    public function index(Request $request, int $examId): JsonResponse
    {
        $exam = $this->findGovernedExam($request, $examId);
        if (!$exam) {
            return $this->notFound();
        }

        $items = DocxImport::with('uploader:id,name')
            ->where('exam_id', $exam->id)
            ->orderByDesc('created_at')
            ->get()
            ->map(fn (DocxImport $import) => $this->importPayload($import, false))
            ->values();

        return $this->successResponse(['items' => $items], 'Import history loaded.');
    }

    public function show(Request $request, int $importId): JsonResponse
    {
        $import = $this->findImport($request, $importId);
        if (!$import) {
            return $this->notFound();
        }

        return $this->successResponse($this->importPayload($import, true), 'Import loaded.');
    }

    public function extract(Request $request, int $importId): JsonResponse
    {
        $import = $this->findImport($request, $importId);
        if (!$import) {
            return $this->notFound();
        }
        if ($import->questions()->where('status', 'imported')->exists()) {
            return $this->errorResponse('This document already has imported questions and cannot be re-extracted.', 409);
        }
        if ($guard = $this->assertNotStarted($import->exam)) {
            return $guard;
        }

        $this->extractInto($import);

        return $this->successResponse($this->importPayload($import->fresh(), true), 'Document extracted again.');
    }

    /* ── draft review ────────────────────────────────────────── */

    public function updateDraft(Request $request, int $importId, int $draftId): JsonResponse
    {
        $import = $this->findImport($request, $importId);
        if (!$import) {
            return $this->notFound();
        }

        $draft = $import->questions()->whereKey($draftId)->first();
        if (!$draft) {
            return $this->notFound('Question draft not found.');
        }
        if ($draft->status === 'imported') {
            return $this->errorResponse('An imported question can no longer be edited here.', 409);
        }

        $allowed = [
            'question_text',
            'question_type',
            'points',
            'difficulty',
            'bloom_level',
            'answer',
            'explanation',
            'expected_answer',
            'instructions',
            'options',
            'matching',
            'section',
            'passage',
            'images',
        ];

        $payload = $draft->payload ?? [];
        foreach ($allowed as $key) {
            if ($request->exists($key)) {
                $payload[$key] = $request->input($key);
            }
        }

        [$payload, $problems] = $this->extractor->revalidate($payload);
        $problems = $this->withDuplicateProblem(
            $problems,
            $payload,
            $this->examQuestionIndex($import->exam)
        );

        $draft->update([
            'payload' => $payload,
            'question_type' => $payload['question_type'],
            'problems' => $problems,
        ]);

        $this->refreshStats($import);

        return $this->successResponse($this->draftPayload($draft->fresh()), 'Question draft saved.');
    }

    public function skip(Request $request, int $importId, int $draftId): JsonResponse
    {
        return $this->setSkipped($request, $importId, $draftId, true);
    }

    public function restore(Request $request, int $importId, int $draftId): JsonResponse
    {
        return $this->setSkipped($request, $importId, $draftId, false);
    }

    public function setSkipped(Request $request, int $importId, int $draftId, bool $skipped): JsonResponse
    {
        $import = $this->findImport($request, $importId);
        if (!$import) {
            return $this->notFound();
        }

        $draft = $import->questions()->whereKey($draftId)->first();
        if (!$draft) {
            return $this->notFound('Question draft not found.');
        }
        if ($draft->status === 'imported') {
            return $this->errorResponse('An imported question cannot be skipped.', 409);
        }

        $draft->update(['status' => $skipped ? 'skipped' : 'draft']);

        $this->refreshStats($import);

        return $this->successResponse(
            $this->draftPayload($draft->fresh()),
            $skipped ? 'Question skipped.' : 'Question restored.'
        );
    }

    /* ── import ──────────────────────────────────────────────── */

    public function run(Request $request, int $importId): JsonResponse
    {
        $import = $this->findImport($request, $importId);
        if (!$import) {
            return $this->notFound();
        }
        if ($guard = $this->assertNotStarted($import->exam)) {
            return $guard;
        }

        $request->validate([
            'question_ids' => 'nullable|array',
            'question_ids.*' => 'integer',
            'create_sections' => 'nullable|boolean',
        ]);

        $user = $request->user();
        $drafts = $import->questions()->get();

        $requested = $request->input('question_ids');
        if (is_array($requested) && $requested !== []) {
            $wanted = array_map('intval', $requested);
            $drafts = $drafts->filter(fn (DocxImportQuestion $draft) => in_array($draft->id, $wanted, true));
        }

        $createSections = $request->boolean('create_sections', (bool) ($import->settings['create_sections'] ?? false));

        $report = [
            'imported' => [],
            'skipped' => [],
            'failed' => [],
        ];

        $nextOrder = (int) DB::table('exam_questions')->where('exam_id', $import->exam_id)->max('order_number');
        $passages = [];
        $sections = [];
        $duplicateIndex = $this->examQuestionIndex($import->exam);

        foreach ($drafts as $draft) {
            if ($draft->status === 'imported') {
                $report['skipped'][] = ['id' => $draft->id, 'reason' => 'Already imported.'];
                continue;
            }
            if ($draft->status === 'skipped') {
                $report['skipped'][] = ['id' => $draft->id, 'reason' => 'Skipped by the reviewer.'];
                continue;
            }

            [$payload, $problems] = $this->extractor->revalidate($draft->payload ?? []);
            $problems = $this->withDuplicateProblem($problems, $payload, $duplicateIndex);
            if ($problems !== []) {
                $draft->update([
                    'payload' => $payload,
                    'question_type' => $payload['question_type'],
                    'problems' => $problems,
                    'status' => 'failed',
                    'error' => 'This question still has unresolved problems.',
                ]);
                $report['failed'][] = [
                    'id' => $draft->id,
                    'reason' => 'This question still has unresolved problems.',
                    'problems' => array_column($problems, 'message'),
                ];
                continue;
            }

            try {
                $questionId = DB::transaction(function () use (
                    $import,
                    $draft,
                    $payload,
                    $user,
                    $createSections,
                    &$nextOrder,
                    &$passages,
                    &$sections
                ) {
                    return $this->materializeQuestion(
                        $import,
                        $payload,
                        $user,
                        $createSections,
                        $nextOrder,
                        $passages,
                        $sections
                    );
                });

                $nextOrder++;

                $draft->update([
                    'payload' => $payload,
                    'question_type' => $payload['question_type'],
                    'problems' => [],
                    'status' => 'imported',
                    'question_id' => $questionId,
                    'imported_at' => now(),
                    'error' => null,
                ]);

                $questionKey = $this->questionKey((string) $payload['question_type'], $payload['question_text'] ?? '');
                if ($questionKey !== '') {
                    $duplicateIndex[$questionKey] = $questionId;
                }

                $report['imported'][] = [
                    'id' => $draft->id,
                    'question_id' => $questionId,
                    'position' => $draft->position,
                ];
            } catch (\Throwable $e) {
                report($e);
                $draft->update([
                    'status' => 'failed',
                    'error' => 'The question could not be created: ' . $e->getMessage(),
                ]);
                $report['failed'][] = ['id' => $draft->id, 'reason' => $draft->error];
            }
        }

        $import->refresh();
        $remaining = $import->questions()->where('status', 'draft')->count();
        $importedTotal = $import->questions()->where('status', 'imported')->count();

        $status = $importedTotal > 0
            ? ($remaining > 0 ? 'partial' : 'imported')
            : $import->status;
        $import->update([
            'status' => $status,
            'imported_at' => $importedTotal > 0 ? ($import->imported_at ?? now()) : null,
        ]);

        $this->refreshStats($import);

        $summary = [
            'detected' => $import->questions()->count(),
            'imported' => count($report['imported']),
            'skipped' => count($report['skipped']),
            'failed' => count($report['failed']),
            'remaining' => $remaining,
        ];

        return $this->successResponse([
            'import' => $this->importPayload($import->fresh(), true),
            'report' => $report,
            'summary' => $summary,
        ], sprintf(
            '%d of %d question%s imported.',
            $summary['imported'],
            $summary['detected'],
            $summary['detected'] === 1 ? '' : 's'
        ));
    }

    public function destroy(Request $request, int $importId): JsonResponse
    {
        $import = $this->findImport($request, $importId);
        if (!$import) {
            return $this->notFound();
        }
        if ($import->questions()->where('status', 'imported')->exists()) {
            return $this->errorResponse('This document already has imported questions and cannot be deleted.', 409);
        }

        if ($import->storage_path && Storage::disk('local')->exists($import->storage_path)) {
            Storage::disk('local')->delete($import->storage_path);
        }

        $import->delete();

        return $this->noContentResponse('Import removed.');
    }

    /* ── template ────────────────────────────────────────────── */

    public function template(): StreamedResponse|JsonResponse
    {
        // Prefer the generated template at the backend root; fall back to the
        // bundled copy so a fresh checkout still serves a valid document.
        $candidates = [
            base_path('Question_Import_Template.docx'),
            resource_path('templates/question_import_template.docx'),
        ];
        $path = null;
        foreach ($candidates as $candidate) {
            if (is_file($candidate)) {
                $path = $candidate;
                break;
            }
        }

        if (! $path) {
            return $this->errorResponse('The Word template is not available on this server.', 500);
        }

        return response()->streamDownload(function () use ($path) {
            readfile($path);
        }, 'Ofijan-Question-Import-Template.docx', [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            'Content-Length' => (string) filesize($path),
        ]);
    }

    /* ── materialisation ─────────────────────────────────────── */

    private function materializeQuestion(
        DocxImport $import,
        array $payload,
        User $user,
        bool $createSections,
        int $orderNumber,
        array &$passages,
        array &$sections
    ): int {
        $type = $payload['question_type'];

        $taxonomy = is_array($payload['taxonomy'] ?? null) ? $payload['taxonomy'] : [];
        $documentTaxonomy = trim((string) ($taxonomy['course'] ?? '')) !== ''
            || trim((string) ($taxonomy['chapter'] ?? '')) !== ''
            || trim((string) ($taxonomy['topic'] ?? '')) !== '';

        $topic = null;
        $resolvedTopicId = (int) ($taxonomy['topic_id'] ?? 0);
        if ($resolvedTopicId > 0) {
            $topic = Topic::find($resolvedTopicId);
        }

        // Legacy documents without taxonomy headers keep the configured topic
        // (or the previous General fallback). Once the document names any part
        // of the hierarchy, never silently redirect it to General.
        if (! $topic && ! $documentTaxonomy) {
            $configuredTopicId = (int) ($import->settings['topic_id'] ?? 0);
            if ($configuredTopicId > 0) {
                $topic = Topic::find($configuredTopicId);
            }
            if (! $topic) {
                $topic = Topic::firstOrCreate(
                    ['topic_name' => 'General'],
                    ['subject' => null, 'description' => null, 'is_active' => true]
                );
            }
        }

        $topicId = $topic?->id;
        $courseId = (int) ($taxonomy['course_id'] ?? 0) ?: $topic?->chapter?->course_id;
        $chapterId = (int) ($taxonomy['chapter_id'] ?? 0) ?: $topic?->chapter_id;

        $passageId = null;
        $passagePayload = $payload['passage'] ?? null;
        if (is_array($passagePayload) && trim((string) ($passagePayload['content'] ?? '')) !== '') {
            $key = (string) ($passagePayload['key'] ?? ('passage-' . $payload['position']));
            if (! isset($passages[$key])) {
                $passage = Passage::create([
                    'title' => $passagePayload['title'] ?? null,
                    'content' => $passagePayload['content'],
                ]);
                $passages[$key] = $passage->id;
            }
            $passageId = $passages[$key];
        }

        $answer = $payload['answer'] ?? null;
        if ($type === 'multiple_choice') {
            $correct = array_values(array_map(
                fn ($option) => $option['label'],
                array_filter($payload['options'] ?? [], fn ($option) => ! empty($option['is_correct']))
            ));
            if ($correct !== []) {
                $answer = implode(', ', $correct);
            }
        }

        $question = Question::create([
            'question_text' => $payload['question_text'],
            'question_type' => $type,
            'points' => max(1, (int) ($payload['points'] ?? 1)),
            'difficulty' => $payload['difficulty'] ?? null,
            'bloom_level' => $payload['bloom_level'] ?? null,
            'answer' => $answer,
            'explanation' => $payload['explanation'] ?? null,
            'approved' => true,
            'created_by' => $user->id,
            'topic_id' => $topicId,
            'course_id' => $courseId ?: null,
            'chapter_id' => $chapterId ?: null,
            'passage_id' => $passageId,
            'order_number' => $orderNumber,
        ]);

        foreach (($payload['options'] ?? []) as $option) {
            if (trim((string) ($option['text'] ?? '')) === '') {
                continue;
            }
            QuestionOption::create([
                'question_id' => $question->id,
                'option_label' => $option['label'] ?? null,
                'option_text' => $option['text'],
                'is_correct' => (bool) ($option['is_correct'] ?? false),
            ]);
        }

        if ($type === 'matching' && is_array($payload['matching'] ?? null)) {
            $pairs = $this->matchingPairsFrom($payload['matching']);
            foreach ($pairs as $pair) {
                MatchingPair::create([
                    'question_id' => $question->id,
                    'left_item' => $pair['left_item'],
                    'right_item' => $pair['right_item'],
                ]);
            }
        }

        if ($type === 'blank') {
            $answerText = trim((string) ($payload['answer'] ?? ''));
            if ($answerText !== '') {
                BlankAnswer::create([
                    'question_id' => $question->id,
                    'correct_answer' => $answerText,
                ]);
            }
        }

        DB::table('exam_questions')->insert([
            'exam_id' => $import->exam_id,
            'question_id' => $question->id,
            'order_number' => $orderNumber,
            'points' => max(1, (int) ($payload['points'] ?? 1)),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        if ($createSections && is_array($payload['section'] ?? null)) {
            $title = trim((string) ($payload['section']['title'] ?? ''));
            if ($title !== '') {
                $key = $import->exam_id . ':' . $title;
                if (! isset($sections[$key])) {
                    $sections[$key] = ExamSection::firstOrCreate(
                        ['exam_id' => $import->exam_id, 'title' => $title],
                        [
                            'heading_style' => 'section',
                            'numbering_style' => 'arabic',
                            'order' => ExamSection::where('exam_id', $import->exam_id)->max('order') + 1,
                        ]
                    )->id;
                }
                $sectionId = $sections[$key];
                DB::table('section_questions')->insert([
                    'section_id' => $sectionId,
                    'question_id' => $question->id,
                    'order' => DB::table('section_questions')->where('section_id', $sectionId)->count() + 1,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        }

        return $question->id;
    }

    /** @return array<int, array{left_item: string, right_item: string}> */
    private function matchingPairsFrom(array $matching): array
    {
        $columnA = array_values($matching['column_a'] ?? []);
        $columnB = array_values($matching['column_b'] ?? []);
        $pairs = [];

        foreach (($matching['pairs'] ?? []) as $pair) {
            $left = $columnA[((int) $pair['left']) - 1] ?? null;
            $rightIndex = ord((string) $pair['right']) - 65;
            $right = $columnB[$rightIndex] ?? null;
            if ($left !== null && $right !== null) {
                $pairs[] = ['left_item' => $left, 'right_item' => $right];
            }
        }

        return $pairs;
    }

    /* ── extraction + stats ──────────────────────────────────── */

    private function extractInto(DocxImport $import): void
    {
        try {
            $absolute = $import->storage_path
                ? Storage::disk('local')->path($import->storage_path)
                : null;

            if (! $absolute || ! is_file($absolute)) {
                throw new \RuntimeException('The uploaded file could not be found.');
            }

            $result = $this->extractor->extractFile($absolute);
            $duplicateIndex = $this->examQuestionIndex($import->exam);

            DB::transaction(function () use ($import, $result, $duplicateIndex) {
                $import->questions()->where('status', '!=', 'imported')->delete();

                foreach ($result['drafts'] as $draft) {
                    $problems = $this->withDuplicateProblem($draft['problems'], $draft['payload'], $duplicateIndex);
                    DocxImportQuestion::create([
                        'docx_import_id' => $import->id,
                        'position' => $draft['position'],
                        'question_type' => $draft['question_type'],
                        'status' => 'draft',
                        'problems' => $problems,
                        'payload' => $draft['payload'],
                    ]);
                }

                $import->update([
                    'status' => 'extracted',
                    'warnings' => $result['warnings'],
                    'error' => null,
                    'extracted_at' => now(),
                ]);
            });
        } catch (\Throwable $e) {
            report($e);
            $import->update([
                'status' => 'failed',
                'error' => 'The document could not be read: ' . $e->getMessage(),
            ]);
        }

        $this->refreshStats($import->fresh());
    }

    private function refreshStats(DocxImport $import): void
    {
        $drafts = $import->questions()->get();
        $stats = [
            'detected' => $drafts->count(),
            'valid' => $drafts->filter(fn ($d) => $d->status === 'draft' && empty($d->problems))->count(),
            'needs_review' => $drafts->filter(fn ($d) => $d->status === 'draft' && ! empty($d->problems))->count(),
            'missing_answers' => $drafts->filter(fn ($d) => collect($d->problems ?? [])->contains('code', 'missing_answer'))->count(),
            'invalid_structures' => $drafts->filter(fn ($d) => collect($d->problems ?? [])->contains('code', 'matching_incomplete'))->count(),
            'possible_duplicates' => $drafts->filter(fn ($d) => collect($d->problems ?? [])->contains('code', 'duplicate_question'))->count(),
            'missing_media' => 0,
            'total_points' => (int) $drafts->sum(fn ($d) => (int) ($d->payload['points'] ?? 0)),
            'passages' => $drafts->filter(fn ($d) => ! empty($d->payload['passage']))->count(),
            'sections' => $drafts->filter(fn ($d) => ! empty($d->payload['section']['title']))->count(),
            'images' => (int) $drafts->sum(fn ($d) => count($d->payload['images'] ?? [])),
            'tables' => 0,
            'imported' => $drafts->where('status', 'imported')->count(),
            'remaining' => $drafts->where('status', 'draft')->count(),
            'by_type' => $drafts->groupBy('question_type')->map->count()->toArray(),
        ];

        $import->update(['stats' => $stats]);
    }

    /* ── serialisation ───────────────────────────────────────── */

    private function importPayload(DocxImport $import, bool $withQuestions): array
    {
        $import->loadMissing(['exam:id,exam_title', 'uploader:id,name']);

        $data = [
            'id' => $import->id,
            'exam_id' => $import->exam_id,
            'exam_title' => $import->exam?->exam_title,
            'uploaded_by' => $import->uploader ? [
                'id' => $import->uploader->id,
                'name' => $import->uploader->name,
            ] : null,
            'original_filename' => $import->original_filename,
            'size' => (int) $import->size,
            'status' => $import->status,
            'stats' => $import->stats ?? [
                'detected' => 0,
                'valid' => 0,
                'needs_review' => 0,
                'missing_answers' => 0,
                'possible_duplicates' => 0,
                'total_points' => 0,
                'passages' => 0,
                'sections' => 0,
                'images' => 0,
                'tables' => 0,
                'by_type' => [],
            ],
            'warnings' => $import->warnings ?? [],
            'error' => $import->error,
            'repeat_upload' => (bool) ($import->settings['repeat_upload'] ?? false),
            'created_at' => optional($import->created_at)->toIso8601String(),
            'imported_at' => optional($import->imported_at)->toIso8601String(),
            'settings' => $import->settings ?? [],
        ];

        if ($withQuestions) {
            $data['questions'] = $import->questions()
                ->get()
                ->map(fn (DocxImportQuestion $draft) => $this->draftPayload($draft))
                ->values()
                ->all();
        }

        return $data;
    }

    private function draftPayload(DocxImportQuestion $draft): array
    {
        $payload = $draft->payload ?? [];
        $problems = $draft->problems ?? [];

        return [
            'id' => $draft->id,
            'position' => $draft->position,
            'status' => $draft->status,
            'question_id' => $draft->question_id,
            'error' => $draft->error,
            'imported_at' => optional($draft->imported_at)->toIso8601String(),
            'problems' => $problems,
            'can_import' => $draft->status === 'draft' && $problems === [],
            'payload' => $payload,
        ];
    }

    /* ── duplicate detection ─────────────────────────────────── */

    private function hashUploadedFile(UploadedFile $file): ?string
    {
        $path = $file->getRealPath();
        if (! $path || ! is_file($path)) {
            return null;
        }

        $hash = hash_file('sha256', $path);

        return is_string($hash) ? $hash : null;
    }

    private function findDuplicateUpload(int $examId, string $hash): ?DocxImport
    {
        $imports = DocxImport::where('exam_id', $examId)->orderByDesc('id')->get();

        foreach ($imports as $import) {
            $storedHash = (string) ($import->settings['file_hash'] ?? '');

            // Imports created before hashes were stored are compared once and
            // backfilled, so the next upload does not re-read every document.
            if ($storedHash === '' && $import->storage_path && Storage::disk('local')->exists($import->storage_path)) {
                $path = Storage::disk('local')->path($import->storage_path);
                $computed = is_file($path) ? hash_file('sha256', $path) : false;
                if (is_string($computed)) {
                    $storedHash = $computed;
                    $settings = $import->settings ?? [];
                    $settings['file_hash'] = $computed;
                    $import->update(['settings' => $settings]);
                }
            }

            if ($storedHash !== '' && hash_equals($storedHash, $hash)) {
                return $import;
            }
        }

        return null;
    }

    /** @return array<string, int> */
    private function examQuestionIndex(?Exam $exam): array
    {
        if (! $exam) {
            return [];
        }

        $index = [];
        $questions = $exam->questions()->get(['questions.id', 'questions.question_text', 'questions.question_type']);

        foreach ($questions as $question) {
            $key = $this->questionKey((string) $question->question_type, (string) $question->question_text);
            if ($key !== '' && ! isset($index[$key])) {
                $index[$key] = (int) $question->id;
            }
        }

        return $index;
    }

    private function questionKey(string $type, ?string $text): string
    {
        $normalized = Str::lower(Str::squish((string) $text));

        return $normalized === '' ? '' : $type . '|' . $normalized;
    }

    /**
     * @param array<int, array{code: string, message: string}> $problems
     * @param array<string, int> $index
     * @return array<int, array{code: string, message: string}>
     */
    private function withDuplicateProblem(array $problems, array $payload, array $index): array
    {
        $key = $this->questionKey(
            (string) ($payload['question_type'] ?? ''),
            $payload['question_text'] ?? ''
        );
        $existingId = $key !== '' ? ($index[$key] ?? null) : null;

        if (! $existingId) {
            return $problems;
        }

        foreach ($problems as $problem) {
            if (($problem['code'] ?? '') === 'duplicate_question') {
                return $problems;
            }
        }

        $problems[] = [
            'code' => 'duplicate_question',
            'message' => sprintf(
                'This question already exists in the examination as question #%d. Skip it or change the question text before importing.',
                $existingId
            ),
        ];

        return $problems;
    }

    /* ── authorization helpers ───────────────────────────────── */

    private function isStaff(User $user): bool
    {
        return $user->hasAnyRole(['admin']);
    }

    private function findGovernedExam(Request $request, int $id): ?Exam
    {
        $user = $request->user();

        $query = Exam::whereKey($id);
        if (! $this->isStaff($user)) {
            $query->where('created_by', $user->id);
        }

        $exam = $query->first();

        if (! $exam) {
            return null;
        }
        if (! RealExamService::isRealExam($exam) || ! ExamLifecycle::isGoverned($exam)) {
            return null;
        }

        return $exam;
    }

    private function findImport(Request $request, int $id): ?DocxImport
    {
        $import = DocxImport::with(['exam', 'uploader:id,name'])->find($id);
        if (! $import || ! $import->exam) {
            return null;
        }

        $user = $request->user();
        if (! $this->isStaff($user) && (int) $import->exam->created_by !== (int) $user->id) {
            return null;
        }

        return $import;
    }

    private function assertNotStarted(Exam $exam): ?JsonResponse
    {
        if (in_array($exam->lifecycle_status, [ExamLifecycle::STARTED, ExamLifecycle::COMPLETED], true)) {
            return $this->errorResponse(
                'This exam has already been started. Questions can no longer be imported.',
                409
            );
        }

        return null;
    }

    private function notFound(string $message = 'Import not found.'): JsonResponse
    {
        return $this->errorResponse($message, 404);
    }
}
