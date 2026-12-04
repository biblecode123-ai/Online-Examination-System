<?php

namespace App\Http\Controllers\Api\V1\Chapter;

use App\Http\Controllers\Api\V1\BaseController;
use App\Models\Chapter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ChapterController extends BaseController
{
    public function index(Request $request): JsonResponse
    {
        $query = Chapter::with('course');

        if ($request->has('course_id')) {
            $query->where('course_id', $request->course_id);
        }

        if ($request->has('search')) {
            $query->where('name', 'like', "%{$request->search}%");
        }

        $chapters = $query->orderBy('order_index')
            ->orderBy('name')
            ->paginate($request->get('per_page', 15));

        return $this->paginatedResponse($chapters);
    }

    public function byCourse(int $courseId): JsonResponse
    {
        $chapters = Chapter::where('course_id', $courseId)
            ->withCount('topics')
            ->orderBy('order_index')
            ->orderBy('name')
            ->get();

        return $this->successResponse($chapters);
    }

    public function show(int $id): JsonResponse
    {
        $chapter = Chapter::with([
            'course',
            'topics' => fn($q) => $q->withCount('questions')->orderBy('order_index'),
        ])->find($id);

        if (!$chapter) {
            return $this->notFoundResponse('Chapter not found');
        }

        return $this->successResponse($chapter);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'course_id' => 'required|exists:courses,id',
            'name' => 'required|string|max:255',
            'order_index' => 'nullable|integer|min:0',
            'description' => 'nullable|string',
            'learning_objectives' => 'nullable|array',
            'is_active' => 'nullable|boolean',
        ]);

        $chapter = Chapter::create($validated);
        $chapter->load('course');

        return $this->createdResponse($chapter);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $chapter = Chapter::find($id);

        if (!$chapter) {
            return $this->notFoundResponse('Chapter not found');
        }

        $validated = $request->validate([
            'name' => 'sometimes|string|max:255',
            'order_index' => 'nullable|integer|min:0',
            'description' => 'nullable|string',
            'learning_objectives' => 'nullable|array',
            'is_active' => 'nullable|boolean',
        ]);

        $chapter->update($validated);

        return $this->successResponse($chapter);
    }

    public function destroy(int $id): JsonResponse
    {
        $chapter = Chapter::find($id);

        if (!$chapter) {
            return $this->notFoundResponse('Chapter not found');
        }

        $chapter->delete();

        return $this->noContentResponse();
    }
}
