<?php

namespace App\Http\Controllers\Api\V1\Subtopic;

use App\Http\Controllers\Api\V1\BaseController;
use App\Models\Subtopic;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SubtopicController extends \App\Http\Controllers\Api\V1\BaseController
{
    public function index(Request $request): JsonResponse
    {
        $query = Subtopic::with('topic')
            ->where('is_active', true);

        if ($request->has('topic_id')) {
            $query->where('topic_id', $request->topic_id);
        }

        $subtopics = $query->orderBy('sort_order')
            ->paginate($request->get('per_page', 15));

        return $this->resourceCollectionResponse($subtopics);
    }

    public function show(int $id): JsonResponse
    {
        $subtopic = Subtopic::with('topic')->find($id);

        if (!$subtopic) {
            return $this->notFoundResponse('Subtopic not found');
        }

        return $this->resourceResponse($subtopic);
    }

    public function byTopic(int $topicId): JsonResponse
    {
        $subtopics = Subtopic::where('topic_id', $topicId)
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->get();

        return $this->successResponse($subtopics);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'topic_id' => 'required|exists:topics,id',
            'title' => 'required|string|max:255',
            'content' => 'nullable|string',
            'sort_order' => 'integer|default:0',
            'is_active' => 'boolean|default:true',
            'has_visualization' => 'boolean|default:false',
            'visualization_type' => 'nullable|string|max:100',
            'visualization_config' => 'nullable|array',
        ]);

        $subtopic = Subtopic::create($validated);

        return $this->createdResponse($subtopic);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $subtopic = Subtopic::find($id);

        if (!$subtopic) {
            return $this->notFoundResponse('Subtopic not found');
        }

        $validated = $request->validate([
            'topic_id' => 'sometimes|exists:topics,id',
            'title' => 'sometimes|string|max:255',
            'content' => 'nullable|string',
            'sort_order' => 'integer',
            'is_active' => 'boolean',
            'has_visualization' => 'boolean',
            'visualization_type' => 'nullable|string|max:100',
            'visualization_config' => 'nullable|array',
        ]);

        $subtopic->update($validated);

        return $this->successResponse($subtopic);
    }

    public function destroy(int $id): JsonResponse
    {
        $subtopic = Subtopic::find($id);

        if (!$subtopic) {
            return $this->notFoundResponse('Subtopic not found');
        }

        $subtopic->delete();

        return $this->noContentResponse();
    }
}
