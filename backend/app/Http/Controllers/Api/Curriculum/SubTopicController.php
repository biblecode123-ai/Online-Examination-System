<?php

namespace App\Http\Controllers\Api\Curriculum;

use App\Http\Controllers\Controller;
use App\Models\SubTopic;
use App\Http\Requests\StoreSubTopicRequest;
use App\Http\Requests\UpdateSubTopicRequest;
use App\Http\Resources\SubTopicResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SubTopicController extends Controller
{
    public function index(Request $request)
    {
        $query = SubTopic::query();
        if ($request->has('topic_id')) {
            $query->where('topic_id', $request->topic_id);
        }
        $perPage = $request->get('per_page', 15);
        return SubTopicResource::collection($query->paginate($perPage));
    }

    public function store(StoreSubTopicRequest $request): SubTopicResource
    {
        $subTopic = SubTopic::create($request->validated());
        return new SubTopicResource($subTopic);
    }

    public function show($id): SubTopicResource
    {
        $subTopic = SubTopic::findOrFail($id);
        return new SubTopicResource($subTopic);
    }

    public function update(UpdateSubTopicRequest $request, $id): SubTopicResource
    {
        $subTopic = SubTopic::findOrFail($id);
        $subTopic->update($request->validated());
        return new SubTopicResource($subTopic);
    }

    public function destroy($id): JsonResponse
    {
        $subTopic = SubTopic::findOrFail($id);
        $subTopic->delete();
        return response()->json(['message' => 'SubTopic deleted successfully']);
    }
}
