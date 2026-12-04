<?php

namespace App\Http\Controllers;

use App\Services\StudyMaterialService;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;

class StudyMaterialController extends Controller
{
    protected StudyMaterialService $materialService;

    public function __construct(StudyMaterialService $materialService)
    {
        $this->materialService = $materialService;
        $this->middleware('audience')->only(['trackView', 'trackDownload']);
    }

    /**
     * Upload a new study material.
     *
     * @param Request $request
     * @return JsonResponse
     */
    public function upload(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'title' => 'required|string|max:255',
            'description' => 'nullable|string',
            'type' => 'required|in:blueprint,short_note,book,other',
            'material_type' => 'required|in:pdf,doc,docx,txt,image,video,youtube_link,other',
            'file' => 'required_if:material_type,pdf,doc,docx,txt,image,video|file|max:102400',
            'material_url' => 'required_if:material_type,youtube_link|url',
            'youtube_id' => 'nullable|string',
            'video_duration' => 'nullable|integer',
            'course_id' => 'required|exists:courses,id',
            'department_id' => 'nullable|exists:departments,id',
            'chapter_id' => 'nullable|exists:chapters,id',
            'topic_id' => 'nullable|exists:topics,id',
            'sub_topic_id' => 'nullable|exists:sub_topics,id',
            'content' => 'nullable|string',
            'is_active' => 'boolean',
            'is_recommended' => 'boolean',
        ]);

        // Hierarchy validation
        if (!empty($validated['chapter_id']) && empty($validated['course_id'])) {
            return response()->json(['success' => false, 'message' => 'course_id is required when chapter_id is provided'], 422);
        }
        if (!empty($validated['topic_id']) && empty($validated['chapter_id'])) {
            return response()->json(['success' => false, 'message' => 'chapter_id is required when topic_id is provided'], 422);
        }
        if (!empty($validated['sub_topic_id']) && empty($validated['topic_id'])) {
            return response()->json(['success' => false, 'message' => 'topic_id is required when sub_topic_id is provided'], 422);
        }

        try {
            $material = $this->materialService->uploadMaterial($validated, auth()->id());

            return response()->json([
                'success' => true,
                'message' => 'Material uploaded successfully',
                'data' => $material,
            ], 201);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to upload material',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Search study materials.
     *
     * @param Request $request
     * @return JsonResponse
     */
    public function search(Request $request): JsonResponse
    {
        $searchTerm = $request->get('search', '');
        $filters = [
            'sub_topic_id' => $request->get('sub_topic_id'),
            'topic_id' => $request->get('topic_id'),
            'chapter_id' => $request->get('chapter_id'),
            'course_id' => $request->get('course_id'),
            'type' => $request->get('type'),
            'material_type' => $request->get('material_type'),
        ];

        $materials = $this->materialService->searchMaterials($searchTerm, $filters);

        // Content never ships through search results — only the protected
        // viewer endpoint delivers note content.
        if (method_exists($materials, 'getCollection')) {
            $materials->getCollection()->each(fn ($m) => $m->makeHidden(['content', 'extracted_content', 'cleaned_content']));
        }

        return response()->json([
            'success' => true,
            'data' => $materials,
        ]);
    }

    /**
     * Get materials by hierarchy.
     *
     * @param Request $request
     * @return JsonResponse
     */
    public function getByHierarchy(Request $request): JsonResponse
    {
        $filters = [
            'sub_topic_id' => $request->get('sub_topic_id'),
            'topic_id' => $request->get('topic_id'),
            'chapter_id' => $request->get('chapter_id'),
            'course_id' => $request->get('course_id'),
        ];

        $limit = $request->get('limit', 10);
        $materials = $this->materialService->getMaterialsByHierarchy($filters, $limit);

        // Same rule: list/hierarchy results are identification-only.
        $materials->each(fn ($m) => $m->makeHidden(['content', 'extracted_content', 'cleaned_content']));

        return response()->json([
            'success' => true,
            'data' => $materials,
        ]);
    }

    /**
     * Get short notes.
     *
     * @param Request $request
     * @return JsonResponse
     */
    public function getShortNotes(Request $request): JsonResponse
    {
        $filters = [
            'sub_topic_id' => $request->get('sub_topic_id'),
            'topic_id' => $request->get('topic_id'),
            'chapter_id' => $request->get('chapter_id'),
            'course_id' => $request->get('course_id'),
            'department_id' => $request->get('department_id'),
        ];

        $perPage = $request->get('per_page', 20);
        $materials = $this->materialService->getShortNotes($filters, $perPage);

        // List responses identify notes — content is delivered only by the
        // authorized protected-viewer endpoint, never through lists.
        $materials->getCollection()->each(function ($m) {
            $m->makeHidden(['content', 'extracted_content', 'cleaned_content']);
        });

        return response()->json([
            'success' => true,
            'data' => $materials,
        ]);
    }

    /**
     * Get weak area recommendations.
     *
     * @param Request $request
     * @return JsonResponse
     */
    public function getWeakAreaRecommendations(Request $request): JsonResponse
    {
        $weakAreas = $request->get('weak_areas', []);
        $limit = $request->get('limit', 20);

        $materials = $this->materialService->getWeakAreaRecommendations($weakAreas, $limit);

        // Identification-only recommendations; content stays behind the viewer.
        $materials->each(fn ($m) => $m->makeHidden(['content', 'extracted_content', 'cleaned_content']));

        return response()->json([
            'success' => true,
            'data' => $materials,
        ]);
    }

    /**
     * Track material view.
     *
     * @param Request $request
     * @param int $id
     * @return JsonResponse
     */
    public function trackView(Request $request, int $id): JsonResponse
    {
        $material = \App\Models\StudyMaterial::findOrFail($id);
        $this->materialService->updateStatistics($material, 'view');

        return response()->json([
            'success' => true,
            'message' => 'View tracked successfully',
        ]);
    }

    /**
     * Track material download.
     *
     * @param Request $request
     * @param int $id
     * @return JsonResponse
     */
    public function trackDownload(Request $request, int $id): JsonResponse
    {
        $material = \App\Models\StudyMaterial::findOrFail($id);
        $this->materialService->updateStatistics($material, 'download');

        return response()->json([
            'success' => true,
            'message' => 'Download tracked successfully',
        ]);
    }
}
