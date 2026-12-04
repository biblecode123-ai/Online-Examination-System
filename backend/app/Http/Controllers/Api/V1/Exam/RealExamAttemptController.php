<?php

namespace App\Http\Controllers\Api\V1\Exam;

use App\Http\Controllers\Api\V1\BaseController;
use App\Models\Exam;
use App\Models\ExamAttempt;
use App\Services\RealExam\RealExamService;
use App\Services\RealExam\RealExamSettings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;

class RealExamAttemptController extends BaseController
{
    /**
     * POST /real-exams/{exam}/verify-password
     * Validate eligibility + password without creating an attempt.
     */
    public function verifyPassword(Request $request, Exam $exam): JsonResponse
    {
        if (! RealExamService::isRealExam($exam)) {
            return $this->errorResponse('Exam not found.', 404);
        }

        $request->validate([
            'password' => 'required|string|max:255',
        ]);

        [$ok, $status, $reason] = RealExamService::preflight($exam, $request->user(), (string) $request->input('password'));

        if (! $ok) {
            return $this->errorResponse($reason, $status);
        }

        $settings = new RealExamSettings($exam);

        return $this->successResponse([
            'exam_id'       => $exam->id,
            'attempt_limit' => $settings->attemptLimit(),
            'settings'      => $settings->toPublicArray(),
        ], 'Password verified.');
    }

    /**
     * POST /real-exams/{exam}/start
     * Transactional attempt creation. If an active session already exists
     * (e.g. page refresh), the existing attempt is resumed - a second
     * attempt is never created and the timer is never reset.
     */
    public function start(Request $request, Exam $exam): JsonResponse
    {
        if (! RealExamService::isRealExam($exam)) {
            return $this->errorResponse('Exam not found.', 404);
        }

        $request->validate([
            'password' => 'nullable|string|max:255',
        ]);

        [$ok, $status, $reason] = RealExamService::preflight($exam, $request->user(), (string) $request->input('password', ''));

        if (! $ok) {
            return $this->errorResponse($reason, $status);
        }

        [$status, $data, $error] = RealExamService::start($exam, $request->user());

        if ($status === 409) {
            // Active session exists: resume it (no new attempt, timer intact).
            $active = ExamAttempt::where('exam_id', $exam->id)
                ->where('user_id', $request->user()->id)
                ->where('attempt_status', 'active')
                ->first();

            if ($active) {
                [, $data, $error] = RealExamService::resume($active, $request->user());

                return $this->successResponse($data, 'Existing attempt resumed.');
            }
        }

        if ($error !== null || $data === null) {
            return $this->errorResponse($error ?? 'Unable to start exam.', $status);
        }

        return $this->successResponse($data, 'Exam started.');
    }

    /**
     * GET /real-exam-attempts/{attempt}
     * Attempt snapshot: server clock, remaining time, answered count, settings.
     */
    public function show(Request $request, ExamAttempt $attempt): JsonResponse
    {
        if ($error = $this->authorizeAttempt($attempt)) {
            return $error;
        }

        $fresh = $attempt->fresh();

        if (RealExamService::isExpired($fresh)) {
            RealExamService::finalizeExpired($fresh);
            $fresh->refresh();
        }

        return $this->successResponse(RealExamService::attemptSnapshot($fresh));
    }


    /**
     * GET /real-exam-attempts/{attempt}/questions
     * Student-safe questions in the attempt stable order.
     * Never exposes is_correct, correct answers, or explanations.
     */
    public function questions(Request $request, ExamAttempt $attempt): JsonResponse
    {
        if ($error = $this->authorizeAttempt($attempt)) {
            return $error;
        }

        $fresh = $attempt->fresh();

        // Reading passages and question-level instructions are shared student
        // content. They must travel with the questions, exactly like the
        // standard (non-Real-Exam) questions endpoint, otherwise a real-exam
        // attempt renders every question without its passage.
        //
        // Every optional structure is probed first: an installation whose
        // database predates the passage or part/section schema must still open
        // the attempt instead of failing with "A database error occurred".
        $hasPassages = Schema::hasTable('passages')
            && Schema::hasColumn('questions', 'passage_id');
        $hasSections = Schema::hasTable('exam_sections')
            && Schema::hasTable('section_questions');

        $relations = ['questions.options', 'questions.instructions', 'instructions'];
        if ($hasPassages) {
            $relations[] = 'questions.passage.instructions';
        }
        if ($hasSections) {
            $relations[] = 'sections.questions';
        }
        $fresh->exam->load($relations);

        if (RealExamService::isExpired($fresh)) {
            RealExamService::finalizeExpired($fresh);

            return $this->errorResponse('This exam attempt has expired.', 423);
        }

        if ($fresh->attempt_status !== 'active') {
            return $this->errorResponse('This exam attempt has ended.', 423);
        }

        $order = $fresh->question_order ?: [];
        if (empty($order)) {
            // Attempts created before the stable question order was stored
            // keep the exam's own question order.
            $order = $fresh->exam->questions->pluck('id')->values()->all();
        }
        $byId = $fresh->exam->questions->getDictionary();

        $sections = ($hasSections && $fresh->exam->relationLoaded('sections') ? $fresh->exam->sections : collect())
            ->sortBy('order')
            ->map(fn($section) => [
                'id' => $section->id,
                'title' => $section->title,
                'heading_style' => $section->heading_style,
                'numbering_style' => $section->numbering_style,
                'instructions' => $section->instructions,
                'shared_material_type' => $section->shared_material_type,
                'shared_material_content' => $section->shared_material_content,
                'media_references' => $section->media_references,
                'formatted_heading' => $section->formatted_heading,
                'question_ids' => $section->questions->pluck('id')->toArray(),
            ]);

        $questions = [];
        foreach ($order as $index => $qid) {
            $q = $byId[$qid] ?? null;
            if (! $q) {
                continue;
            }

            // Student-visible instruction text for this question: its own
            // instructions first, then the passage's. Shared group content is
            // grouped by the client, so only plain text is exposed here.
            $passage = $hasPassages ? $q->passage : null;
            $instructionText = collect()
                ->merge($q->instructions->where('is_active', true)->sortBy('order_index')->pluck('content'))
                ->merge($passage && $passage->instructions
                    ? $passage->instructions->where('is_active', true)->sortBy('order_index')->pluck('content')
                    : collect())
                ->filter()
                ->implode("\n");

            $questions[] = [
                'id'            => $q->id,
                'order_number'  => $index + 1,
                'question_text' => $q->question_text,
                'question_type' => $q->question_type,
                'points'        => $q->points ?? 1,
                'instructions'  => $instructionText !== '' ? $instructionText : null,
                'passage'       => $passage ? [
                    'id'      => $passage->id,
                    'title'   => $passage->title,
                    'content' => $passage->content,
                ] : null,
                'options'       => $q->options->map(fn ($o) => [
                    'id'          => $o->id,
                    'option_text' => $o->option_text,
                ])->values(),
            ];
        }

        $generalInstructions = $fresh->exam->instructions
            ->where('type', 'exam')
            ->where('is_active', true)
            ->sortBy('order_index')
            ->pluck('content')
            ->filter()
            ->implode("\n");

        return $this->successResponse([
            'exam_id'    => $fresh->exam_id,
            'attempt_id' => $fresh->id,
            'general_instructions' => $generalInstructions !== '' ? $generalInstructions : null,
            'questions'  => $questions,
            'sections'   => $sections,
        ]);
    }

    /**
     * POST /real-exam-attempts/{attempt}/answers
     * Idempotent progressive answer save (upsert). Network retries
     * cannot create duplicate answer rows.
     */
    public function saveAnswer(Request $request, ExamAttempt $attempt): JsonResponse
    {
        if ($error = $this->authorizeAttempt($attempt)) {
            return $error;
        }

        $request->validate([
            'question_id' => 'required|integer',
            'option_id'   => 'nullable|integer',
            'answer_text' => 'nullable|string|max:10000',
        ]);

        [$status, $data, $error] = RealExamService::saveAnswer(
            $attempt->fresh(),
            $request->user(),
            (int) $request->input('question_id'),
            $request->filled('option_id') ? (int) $request->input('option_id') : null,
            $request->input('answer_text')
        );

        if ($error !== null) {
            return $this->errorResponse($error, $status);
        }

        return $this->successResponse($data, 'Answer saved.');
    }

    /**
     * POST /real-exam-attempts/{attempt}/heartbeat
     * Update last_activity_at; response carries the authoritative
     * server clock and remaining time.
     */
    public function heartbeat(Request $request, ExamAttempt $attempt): JsonResponse
    {
        if ($error = $this->authorizeAttempt($attempt)) {
            return $error;
        }

        $fresh = $attempt->fresh();

        if (RealExamService::isExpired($fresh)) {
            RealExamService::finalizeExpired($fresh);

            return $this->errorResponse('This exam attempt has expired.', 423);
        }

        $fresh->forceFill(['last_activity_at' => now()])->save();

        return $this->successResponse([
            'attempt_id'        => $fresh->id,
            'server_time'       => now()->toIso8601String(),
            'expires_at'        => optional($fresh->expires_at)->toIso8601String(),
            'remaining_seconds' => $fresh->getRemainingTime(),
            'status'            => $fresh->attempt_status,
        ]);
    }

    /**
     * POST /real-exam-attempts/{attempt}/events
     * Anti-cheating event reporting. Weights and the auto-submit
     * threshold are evaluated server-side only.
     */
    public function reportEvent(Request $request, ExamAttempt $attempt): JsonResponse
    {
        if ($error = $this->authorizeAttempt($attempt)) {
            return $error;
        }

        $request->validate([
            'event_type' => 'required|string|max:64',
            'metadata'   => 'nullable|array|max:20',
        ]);

        $fresh = $attempt->fresh();

        if ($fresh->attempt_status !== 'active') {
            return $this->errorResponse('Attempt is not active.', 422);
        }

        [$event, $score, $error] = RealExamService::recordEvent(
            $fresh,
            $request->user(),
            (string) $request->input('event_type'),
            (array) $request->input('metadata', []),
            'client'
        );

        if ($error !== null || $event === null) {
            return $this->errorResponse($error ?? 'Unknown event type.', 422);
        }

        return $this->successResponse([
            'recorded'         => true,
            'event_type'       => $event->event_type,
            'severity'         => $event->severity,
            'violation_score'  => (int) $score,
            'auto_submitted'   => $fresh->fresh()->attempt_status !== 'active',
        ], 'Event recorded.');
    }

    /**
     * POST /real-exam-attempts/{attempt}/reauthorize
     * Unlocks an escalation-locked attempt after the student re-enters their
     * account password. The timer keeps running; the event is audited.
     */
    public function reauthorize(Request $request, ExamAttempt $attempt): JsonResponse
    {
        if ($error = $this->authorizeAttempt($attempt)) {
            return $error;
        }

        $request->validate([
            'password' => 'required|string|max:255',
        ]);

        [$status, $data, $error] = RealExamService::reauthorize(
            $attempt->fresh(),
            $request->user(),
            (string) $request->input('password')
        );

        if ($error !== null) {
            return $this->errorResponse($error, $status);
        }

        return $this->successResponse($data, 'Attempt unlocked.');
    }
    /**
     * POST /real-exam-attempts/{attempt}/submit
     * Final submission; graded by the backend. Idempotent.
     */
    public function submit(Request $request, ExamAttempt $attempt): JsonResponse
    {
        if ($error = $this->authorizeAttempt($attempt)) {
            return $error;
        }

        [$status, $data, $error] = RealExamService::submit($attempt->fresh(), $request->user());

        if ($error !== null) {
            return $this->errorResponse($error, $status);
        }

        return $this->successResponse($data, 'Exam submitted.');
    }

    /**
     * Ownership + validity guard. Returns null when authorized, otherwise
     * a 404 response (not 403) so other students attempt ids are not
     * distinguishable from nonexistent ones.
     */
    private function authorizeAttempt(ExamAttempt $attempt): ?JsonResponse
    {
        if ((int) $attempt->user_id !== (int) auth()->id()) {
            return $this->errorResponse('Attempt not found.', 404);
        }

        if (! RealExamService::isRealExam($attempt->exam)) {
            return $this->errorResponse('Attempt not found.', 404);
        }

        return null;
    }
}
