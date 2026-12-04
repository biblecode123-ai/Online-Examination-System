<?php

namespace App\Http\Controllers\Api\V1\Media;

use App\Http\Controllers\Api\V1\BaseController;
use App\Models\StudyMaterial;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\Schema;

class StudyMaterialController extends BaseController
{
    public function __construct()
    {
        $this->middleware('audience')->only(['show', 'download']);
    }


    public function index(Request $request): JsonResponse
    {
        $query = StudyMaterial::query()->where('is_active', true);

        // Only load relationships that exist
        $withRelations = ['department', 'course', 'creator'];
        if (Schema::hasColumn('study_materials', 'chapter_id')) {
            $withRelations[] = 'chapter';
        }
        if (Schema::hasColumn('study_materials', 'topic_id')) {
            $withRelations[] = 'topic';
        }
        if (Schema::hasColumn('study_materials', 'sub_topic_id') && class_exists(\App\Models\SubTopic::class)) {
            try {
                $withRelations[] = 'subTopic';
            } catch (\Exception $e) {
                // subTopic relationship may fail if table doesn't exist
            }
        }
        $query->with($withRelations);

        if ($request->has('type')) {
            $query->where('type', $request->type);
        }

        if ($request->has('department_id')) {
            $query->where('department_id', $request->department_id);
        }

        if ($request->has('course_id')) {
            $query->where('course_id', $request->course_id);
        }

        // Drill-down support: notes not attached to any course
        if ($request->boolean('without_course')) {
            $query->whereNull('course_id');
        }

        if ($request->has('search')) {
            $search = $request->search;
            $query->where(function($q) use ($search) {
                $q->where('title', 'like', "%{$search}%")
                  ->orWhere('description', 'like', "%{$search}%");
            });
        }

        // Audience filter: hide premium/tutorial/specific materials the user cannot access
        \App\Services\EntitlementService::applyAudienceFilter($query, $request->user());

        $materials = $query->latest()->paginate(15);

        // Never ship note content (or extraction artifacts) through list
        // endpoints — the protected detail endpoint is the only content path.
        // `content_bullets` is an appended, hard-capped teaser accessor (see
        // StudyMaterial::getContentBulletsAttribute), not the note body.
        $materials->getCollection()->each(function ($m) {
            $m->makeHidden(['content', 'extracted_content', 'cleaned_content']);
            $m->append('content_bullets');
        });

        return $this->paginatedResponse($materials);
    }

    public function store(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'title' => 'required|string|max:255',
            'description' => 'nullable|string',
            'type' => 'required|in:short_note,book',
            'level' => 'nullable|in:department,course,chapter,topic,sub_topic',
            'status' => 'nullable|in:published,draft,archived',
            'material_type' => 'nullable|in:pdf,doc,docx,ppt,pptx,txt,zip,image,video,youtube_link,other',
            'file' => 'nullable|file|max:51200',
            'material_url' => 'nullable|url',
            'course_id' => 'required|exists:courses,id',
            'department_id' => 'nullable|exists:departments,id',
            'chapter_id' => 'nullable|exists:chapters,id',
            'topic_id' => 'nullable|exists:topics,id',
            'sub_topic_id' => 'nullable|exists:sub_topics,id',
            'content' => 'nullable|string',
            'is_active' => 'nullable|boolean',
            'is_recommended' => 'nullable|boolean',
            'audience' => 'nullable|in:public,premium,tutorial,specific',
            'audience_user_ids' => 'nullable|array',
            'audience_user_ids.*' => 'integer|exists:users,id',
        ]);

        if ($validator->fails()) {
            return $this->validationErrorResponse($validator->errors());
        }

        $data = $validator->validated();
        $audienceUserIds = $data['audience_user_ids'] ?? [];
        unset($data['audience_user_ids']);

        // Auto-derive material_type from file extension if not provided
        if (empty($data['material_type']) && $request->hasFile('file')) {
            $ext = strtolower($request->file('file')->getClientOriginalExtension());
            $extMap = [
                'pdf' => 'pdf', 'doc' => 'doc', 'docx' => 'docx',
                'ppt' => 'ppt', 'pptx' => 'pptx', 'txt' => 'txt',
                'jpg' => 'image', 'jpeg' => 'image', 'png' => 'image', 'gif' => 'image', 'webp' => 'image',
                'mp4' => 'video', 'avi' => 'video', 'mov' => 'video',
            ];
            $data['material_type'] = $extMap[$ext] ?? 'other';
        }

        // Hierarchy validation: chapter requires course, topic requires chapter, sub_topic requires topic
        if (!empty($data['chapter_id']) && empty($data['course_id'])) {
            return $this->validationErrorResponse(['chapter_id' => ['course_id is required when chapter_id is provided']]);
        }
        if (!empty($data['topic_id']) && empty($data['chapter_id'])) {
            return $this->validationErrorResponse(['topic_id' => ['chapter_id is required when topic_id is provided']]);
        }
        if (!empty($data['sub_topic_id']) && empty($data['topic_id'])) {
            return $this->validationErrorResponse(['sub_topic_id' => ['topic_id is required when sub_topic_id is provided']]);
        }

        // Full parent-child consistency (the ids must form one unbroken chain,
        // not merely exist — frontend filtering is not sufficient).
        $hierarchy = \App\Support\CurriculumHierarchy::validate(
            $data['chapter_id'] ?? null,
            $data['topic_id'] ?? null,
            $data['sub_topic_id'] ?? null,
            $data['course_id'] ?? null,
            $data['department_id'] ?? null
        );
        if (! $hierarchy['ok']) {
            return $this->validationErrorResponse([$hierarchy['field'] => [$hierarchy['message']]]);
        }

        // A material carries its payload either as an uploaded file, a link,
        // or inline content — exactly one source is required.
        if (! $request->hasFile('file') && empty($data['material_url']) && empty($data['content'] ?? null)) {
            return $this->validationErrorResponse(['file' => ['Provide an uploaded file, a material URL, or inline content.']]);
        }

        // Store file if provided
        if ($request->hasFile('file')) {
            $file = $request->file('file');
            $fileName = time() . '_' . uniqid() . '.' . $file->getClientOriginalExtension();
            // Short notes are protected content: keep them on the PRIVATE disk
            // so no /storage URL can ever serve them without authorization.
            $disk = ($data['type'] ?? null) === 'short_note' ? 'local' : 'public';
            $filePath = $file->storeAs('study_materials', $fileName, $disk);

            $data['file_path'] = $filePath;
            $data['original_filename'] = $file->getClientOriginalName();
            $data['file_extension'] = $file->getClientOriginalExtension();
            $data['file_size'] = $file->getSize();
        }

        $data['created_by'] = auth()->id();
        $data['is_active'] = $data['is_active'] ?? true;
        // file_path is NOT NULL in the schema; URL/inline-only materials get a
        // placeholder instead of failing the insert.
        $data['file_path'] = $data['file_path'] ?? ($data['material_url'] ?? '');

        $material = StudyMaterial::create($data);

        // Sync specific-student assignments
        $material->syncAudienceUsers($audienceUserIds);

        return $this->createdResponse($material->load(['department', 'course', 'chapter', 'topic', 'subTopic', 'creator']), 'Study material uploaded successfully');
    }

    public function show(StudyMaterial $studyMaterial): JsonResponse
    {
        if (!$studyMaterial->is_active) {
            return $this->notFoundResponse('Material not found or inactive');
        }

        $studyMaterial->load(['course', 'chapter', 'topic', 'subTopic', 'creator', 'audienceAssignments']);

        return $this->resourceResponse(new \App\Http\Resources\StudyMaterialResource($studyMaterial));
    }

    public function download(StudyMaterial $studyMaterial)
    {
        if (!$studyMaterial->is_active) {
            return $this->notFoundResponse('Material not found or inactive');
        }

        $user = request()->user('sanctum');

        // Short-note file downloads honor the protection settings: when the
        // admin disables downloads, students cannot pull the underlying file
        // even though the viewer protects the on-screen content. Staff exempt.
        if ((string) $studyMaterial->type === 'short_note'
            && !\App\Services\EntitlementService::isStaff($user)
            && (\App\Services\ShortNoteProtectionService::settings()['short_note_download_disabled'] ?? true)
        ) {
            if ($user) {
                \App\Services\ShortNoteProtectionService::logAccess(
                    $user, $studyMaterial, 'download_denied', request()->ip(), (string) request()->userAgent()
                );
            }
            return $this->errorResponse('Downloads are disabled for this content.', 403);
        }

        // Private-first: protected files live on the private disk so they are
        // never reachable through a public /storage URL; legacy files fall
        // back to the public disk until `study-materials:privatize` runs.
        $disk = Storage::disk('local')->exists($studyMaterial->file_path)
            ? Storage::disk('local')
            : Storage::disk('public');

        if (!Storage::disk('public')->exists($studyMaterial->file_path) && !Storage::disk('local')->exists($studyMaterial->file_path)) {
            return $this->notFoundResponse('File not found on server');
        }

        $studyMaterial->increment('download_count');

        return $disk->download(
            $studyMaterial->file_path,
            $studyMaterial->original_filename ?? 'download.' . $studyMaterial->file_extension
        );
    }

    public function update(Request $request, StudyMaterial $studyMaterial): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'title' => 'sometimes|string|max:255',
            'description' => 'nullable|string',
            'type' => 'sometimes|in:blueprint,short_note,book,other',
            'level' => 'sometimes|in:department,course,chapter,topic,sub_topic',
            'status' => 'sometimes|in:published,draft,archived',
            'material_type' => 'nullable|in:pdf,doc,docx,ppt,pptx,txt,zip,image,video,youtube_link,other',
            'file' => 'nullable|file|max:51200',
            'material_url' => 'nullable|url',
            'course_id' => 'sometimes|required|exists:courses,id',
            'department_id' => 'nullable|exists:departments,id',
            'chapter_id' => 'nullable|exists:chapters,id',
            'topic_id' => 'nullable|exists:topics,id',
            'sub_topic_id' => 'nullable|exists:sub_topics,id',
            'content' => 'nullable|string',
            'is_active' => 'sometimes|boolean',
            'is_recommended' => 'sometimes|boolean',
            'audience' => 'nullable|in:public,premium,tutorial,specific',
            'audience_user_ids' => 'nullable|array',
            'audience_user_ids.*' => 'integer|exists:users,id',
        ]);

        if ($validator->fails()) {
            return $this->validationErrorResponse($validator->errors());
        }

        $data = $validator->validated();
        $audienceUserIds = $data['audience_user_ids'] ?? [];
        unset($data['audience_user_ids']);

        // Media replacement (mirrors store): an uploaded file or a link may be
        // swapped on update. Auto-derive material_type from the extension.
        if (empty($data['material_type']) && $request->hasFile('file')) {
            $ext = strtolower($request->file('file')->getClientOriginalExtension());
            $extMap = [
                'pdf' => 'pdf', 'doc' => 'doc', 'docx' => 'docx',
                'ppt' => 'ppt', 'pptx' => 'pptx', 'txt' => 'txt',
                'jpg' => 'image', 'jpeg' => 'image', 'png' => 'image', 'gif' => 'image', 'webp' => 'image',
                'mp4' => 'video', 'avi' => 'video', 'mov' => 'video',
            ];
            $data['material_type'] = $extMap[$ext] ?? 'other';
        }

        if ($request->hasFile('file')) {
            $file = $request->file('file');

            // Remove the previous file so replacements do not leak storage
            // (the old file may live on either disk — pre- and post-privatize).
            if ($studyMaterial->file_path) {
                if (Storage::disk('local')->exists($studyMaterial->file_path)) {
                    Storage::disk('local')->delete($studyMaterial->file_path);
                }
                if (Storage::disk('public')->exists($studyMaterial->file_path)) {
                    Storage::disk('public')->delete($studyMaterial->file_path);
                }
            }

            $fileName = time() . '_' . uniqid() . '.' . $file->getClientOriginalExtension();
            $disk = (string) $studyMaterial->type === 'short_note' ? 'local' : 'public';
            $data['file_path'] = $file->storeAs('study_materials', $fileName, $disk);
            $data['original_filename'] = $file->getClientOriginalName();
            $data['file_extension'] = $file->getClientOriginalExtension();
            $data['file_size'] = $file->getSize();
        } elseif (!empty($data['material_url']) && empty($studyMaterial->file_path) && !str_starts_with($studyMaterial->file_path ?? '', 'study_materials/')) {
            // file_path is NOT NULL without a default; URL-carried rows get a
            // placeholder so inline/link materials never need a physical file.
            $data['file_path'] = 'study_materials/url_' . uniqid() . '.link';
            $data['material_type'] = $data['material_type'] ?? 'other';
        }

        // Full parent-child consistency on the EFFECTIVE values (submitted +
        // persisted), so a partial update cannot create a broken chain.
        $hierarchy = \App\Support\CurriculumHierarchy::validate(
            $data['chapter_id'] ?? $studyMaterial->chapter_id,
            $data['topic_id'] ?? $studyMaterial->topic_id,
            $data['sub_topic_id'] ?? $studyMaterial->sub_topic_id,
            $data['course_id'] ?? $studyMaterial->course_id,
            $data['department_id'] ?? $studyMaterial->department_id
        );
        if (! $hierarchy['ok']) {
            return $this->validationErrorResponse([$hierarchy['field'] => [$hierarchy['message']]]);
        }

        $studyMaterial->update($data);

        // Sync specific-student assignments only when the request carries the
        // audience state — a partial update (e.g. a status toggle) must never
        // silently wipe existing assignments.
        if ($request->has('audience') || $request->has('audience_user_ids')) {
            $studyMaterial->syncAudienceUsers($audienceUserIds);
        }

        return $this->successResponse($studyMaterial->load(['department', 'course', 'chapter', 'topic', 'subTopic', 'creator']), 'Study material updated successfully');
    }

    public function destroy(StudyMaterial $studyMaterial): JsonResponse
    {
        // The file may live on either disk (pre/post privatization).
        foreach (['local', 'public'] as $diskName) {
            if ($studyMaterial->file_path && Storage::disk($diskName)->exists($studyMaterial->file_path)) {
                Storage::disk($diskName)->delete($studyMaterial->file_path);
            }
        }

        $studyMaterial->delete();

        return $this->noContentResponse('Study material deleted successfully');
    }
}
