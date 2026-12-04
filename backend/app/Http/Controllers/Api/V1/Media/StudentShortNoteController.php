<?php

namespace App\Http\Controllers\Api\V1\Media;

use App\Http\Controllers\Api\V1\BaseController;
use App\Http\Resources\StudentShortNoteResource;
use App\Models\StudyMaterial;
use App\Services\EntitlementService;
use App\Services\ShortNoteProtectionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

/**
 * Student-facing Protected Short Note endpoints.
 *
 * - /short-notes        → lean list (no content) for navigation/discovery
 * - /short-notes/{id}   → protected detail: auth + entitlement + rate limit
 *                          + access logging + sanitized content only
 */
class StudentShortNoteController extends BaseController
{
    public function index(Request $request): JsonResponse
    {
        $query = StudyMaterial::query()
            ->where('type', 'short_note')
            ->where('is_active', true);

        if (Schema::hasColumn('study_materials', 'status')) {
            $query->where(fn ($q) => $q->where('status', 'published')->orWhereNull('status'));
        }

        // Audience-driven visibility in lists (specific = assigned students).
        EntitlementService::applyAudienceFilter($query, $request->user());

        if ($request->filled('course_id')) {
            $query->where('course_id', $request->integer('course_id'));
        }
        if ($request->filled('chapter_id')) {
            $query->where('chapter_id', $request->integer('chapter_id'));
        }
        if ($request->filled('topic_id')) {
            $query->where('topic_id', $request->integer('topic_id'));
        }
        if ($request->filled('sub_topic_id')) {
            $query->where('sub_topic_id', $request->integer('sub_topic_id'));
        }
        if ($request->filled('department_id')) {
            $query->whereHas('course.departments', fn ($q) => $q->where('departments.id', $request->integer('department_id')));
        }
        if ($request->filled('search')) {
            $s = $request->string('search')->trim();
            $query->where(fn ($q) => $q->where('title', 'like', "%{$s}%")->orWhere('description', 'like', "%{$s}%"));
        }

        $perPage = min(max((int) $request->query('per_page', 20), 1), 50);
        $materials = $query->with(['course:id,code,name', 'chapter:id,course_id,name', 'topic:id,chapter_id,topic_name'])
            // NOTE: `topics` has no `name` column — Topic::name is a model
            // accessor over topic_name, so it must not appear in selects.
            ->orderByDesc('is_recommended')
            ->orderByDesc('rating')
            ->orderByDesc('created_at')
            ->paginate($perPage);

        $items = collect($materials->items())
            ->map(fn ($m) => StudentShortNoteResource::listShape($m))
            ->values()
            ->all();

        $paginator = new LengthAwarePaginator(
            $items,
            $materials->total(),
            $materials->perPage(),
            $materials->currentPage(),
            ['path' => $request->url(), 'query' => $request->query()]
        );

        return $this->paginatedResponse($paginator);
    }

    public function show(Request $request, int $id): JsonResponse
    {
        $user = $request->user();

        $material = StudyMaterial::with(['course:id,code,name', 'chapter:id,course_id,name', 'topic:id,chapter_id,topic_name'])
            ->find($id);

        if (!$material) {
            return $this->notFoundResponse('Short note not found.');
        }

        if ($deny = ShortNoteProtectionService::authorize($user, $material)) {
            ShortNoteProtectionService::logAccess($user, $material, 'access_denied', $request->ip(), (string) $request->userAgent());
            return $this->errorResponse($deny[1], $deny[0]);
        }

        $flags = ShortNoteProtectionService::flags();

        // Persist the view count FIRST: `protected_content` / `protection_flags`
        // are transient, authorization-gated attributes and must be attached
        // only AFTER save(), otherwise Eloquent includes them in the UPDATE
        // and fails on environments without those columns.
        $material->view_count = $material->view_count + 1;
        $material->save();

        // Content is attached post-authorization so it can never leak through
        // an unauthenticated or unauthorized path.
        $material->protected_content = ShortNoteProtectionService::sanitize(
            $material->content ?: $material->cleaned_content ?: null
        );

        // Per-user session marker for the client-side watermark (minimum
        // necessary personal info: display name only, no email/ID).
        $material->protection_flags = $flags + [
            'viewer_label' => $user->name,
        ];

        ShortNoteProtectionService::logAccess($user, $material, 'view', $request->ip(), (string) $request->userAgent());

        if (ShortNoteProtectionService::looksLikeExtraction($user)) {
            \Log::warning('short_note_extraction_pattern', [
                'user_id' => $user->id,
                'ip' => $request->ip(),
                'note_id' => $material->id,
            ]);
        }

        return $this->resourceResponse(new StudentShortNoteResource($material));
    }

    /**
     * Stream the PDF file inline for the protected viewer (Content-Disposition:
     * inline) so the browser can embed it. Same auth + entitlement gate as
     * show(); download-disabled short notes are also blocked.
     */
    public function stream(Request $request, int $id)
    {
        $user = $request->user();
        $material = StudyMaterial::find($id);

        if (! $material || $material->type !== 'short_note') {
            return $this->notFoundResponse('Short note not found.');
        }

        if ($deny = ShortNoteProtectionService::authorize($user, $material)) {
            return $this->errorResponse($deny[1], $deny[0]);
        }

        // Enforce download/stream toggle (admin setting).
        if (! \App\Services\EntitlementService::isStaff($user)
            && (ShortNoteProtectionService::settings()['short_note_download_disabled'] ?? true)
        ) {
            return $this->errorResponse('File access is disabled for this content.', 403);
        }

        // Serve from PRIVATE storage when possible — protected documents must
        // never be reachable through a publicly accessible /storage URL. Only
        // this authorized endpoint hands out the bytes. Legacy files still sit
        // on the public disk until `php artisan study-materials:privatize`
        // has moved them; the fallback keeps those working meanwhile.
        $disk = null;
        if ($material->file_path && Storage::disk('local')->exists($material->file_path)) {
            $disk = Storage::disk('local');
        } elseif ($material->file_path && Storage::disk('public')->exists($material->file_path)) {
            $disk = Storage::disk('public');
        }

        if (! $disk) {
            return $this->notFoundResponse('File not found on server');
        }

        ShortNoteProtectionService::logAccess($user, $material, 'stream', $request->ip(), (string) $request->userAgent());

        return $disk->download(
            $material->file_path,
            $material->original_filename ?? 'note.' . ($material->file_extension ?? 'pdf'),
            ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'inline']
        );
    }

    /**
     * Related questions for a short note — same topic first, then same course.
     * Returns questions with options (no answers) so the student can test
     * their understanding after reading the note.
     */
    public function relatedQuestions(Request $request, int $id)
    {
        $user = $request->user();
        $material = StudyMaterial::with(['topic', 'course', 'chapter'])->find($id);

        if (! $material || $material->type !== 'short_note') {
            return $this->notFoundResponse('Short note not found.');
        }

        if ($deny = ShortNoteProtectionService::authorize($user, $material)) {
            return $this->errorResponse($deny[1], $deny[0]);
        }

        $limit = min(max((int) $request->query('limit', 10), 1), 20);

        // Priority: same topic → same course → same chapter. Deduplicate.
        $questionIds = collect();

        if ($material->topic_id) {
            $topicQ = \App\Models\Question::where('topic_id', $material->topic_id)
                ->where('id', '!=', $questionIds->toArray())
                ->pluck('id');
            $questionIds = $questionIds->concat($topicQ);
        }

        if ($questionIds->count() < $limit && $material->course_id) {
            $courseQ = \App\Models\Question::where('course_id', $material->course_id)
                ->whereNotIn('id', $questionIds->toArray())
                ->pluck('id');
            $questionIds = $questionIds->concat($courseQ);
        }

        if ($questionIds->count() < $limit && $material->chapter_id) {
            $chapterQ = \App\Models\Question::where('chapter_id', $material->chapter_id)
                ->whereNotIn('id', $questionIds->toArray())
                ->pluck('id');
            $questionIds = $questionIds->concat($chapterQ);
        }

        $questionIds = $questionIds->take($limit);

        if ($questionIds->isEmpty()) {
            return response()->json(['data' => [], 'meta' => ['total' => 0]]);
        }

        $questions = \App\Models\Question::with([
            'options:id,question_id,option_text,is_correct',
            'topic:id,topic_name',
            'course:id,name',
        ])
            ->whereIn('id', $questionIds)
            ->get()
            ->map(fn ($q) => [
                'id' => $q->id,
                'question_text' => $q->question_text,
                'question_type' => $q->question_type,
                'options' => $q->options->map(fn ($o) => [
                    'id' => $o->id,
                    'option_text' => $o->option_text,
                ]),
                'topic' => $q->topic ? ['id' => $q->topic->id, 'name' => $q->topic->topic_name] : null,
                'course' => $q->course ? ['id' => $q->course->id, 'name' => $q->course->name] : null,
            ]);

        ShortNoteProtectionService::logAccess($user, $material, 'related_questions', $request->ip(), (string) $request->userAgent());

        return response()->json([
            'data' => $questions,
            'meta' => ['total' => $questions->count(), 'note_id' => $id],
        ]);
    }

    /**
     * Client-side protection telemetry: copy/screenshot/print attempts and
     * blur escapes reported by the viewer. Behind auth + rate limiting;
     * event names are strictly allowlisted and the note must be a real
     * short note, so the audit trail cannot be polluted with noise.
     */
    public function reportProtectionEvents(Request $request, int $id): JsonResponse
    {
        $request->validate([
            'event' => ['required', 'string', 'in:copy_attempt,save_attempt,print_attempt,screenshot_attempt,focus_loss,escape_blur_attempt,escalation_locked'],
        ]);

        $exists = StudyMaterial::query()
            ->where('type', 'short_note')
            ->whereKey($id)
            ->exists();

        if (! $exists) {
            return $this->errorResponse('Short note not found.', 404);
        }

        $user = $request->user();
        $eventName = (string) $request->string('event');

        try {
            \App\Models\UserActivityLog::create([
                'user_id' => $user->id,
                'activity_type' => 'short_note_protection_event_' . $eventName,
                'reference_id' => $id,
                "description" => "Client reported '{$eventName}' on short note #{$id}",
                'ip_address' => $request->ip(),
                'user_agent' => substr((string) $request->userAgent(), 0, 500),
            ]);
        } catch (\Throwable $e) {
            \Log::warning('short_note_protection_event_log_failed', ['error' => $e->getMessage()]);
        }

        return $this->successResponse(null, 'Event recorded.');
    }


    /**
     * Progressive-escalation re-authentication: a student whose viewer has
     * been locked (repeated protection violations) must confirm their own
     * account password to continue reading. Hash-verified server-side,
     * rate-limited by the same throttle as the viewer, fully audited.
     */
    public function reauthorize(Request $request, int $id): JsonResponse
    {
        $request->validate(['password' => ['required', 'string']]);

        $user = $request->user();

        if (! Hash::check((string) $request->input('password'), $user->password)) {
            ShortNoteProtectionService::logAccess($user, StudyMaterial::findOrNew($id), 'reauth_failed', $request->ip(), (string) $request->userAgent());
            return $this->errorResponse('Password incorrect. The note stays locked.', 422);
        }

        ShortNoteProtectionService::logAccess($user, StudyMaterial::findOrNew($id), 'reauthorized', $request->ip(), (string) $request->userAgent());

        return $this->successResponse(null, 'Note unlocked for this session.');
    }
}
