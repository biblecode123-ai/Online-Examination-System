<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;

class StudyPlanTargetController extends Controller
{
    public function index($study_plan)
    {
        $studyPlan = \App\Models\StudyPlan::findOrFail($study_plan);
        
        // Ensure the user has access to this study plan
        if (auth()->user()->role?->slug === 'student' && $studyPlan->student_id !== auth()->id()) {
            return response()->json(['message' => 'Unauthorized'], 403);
        }

        $targets = \App\Models\StudyPlanTarget::where('study_plan_id', $study_plan)
            ->with(['course', 'chapter', 'topic', 'subTopic'])
            ->get();

        return \App\Http\Resources\StudyPlanTargetResource::collection($targets);
    }

    public function store(\App\Http\Requests\StoreStudyPlanTargetRequest $request, $study_plan)
    {
        $studyPlan = \App\Models\StudyPlan::findOrFail($study_plan);

        if (auth()->user()->role?->slug === 'student' && $studyPlan->student_id !== auth()->id()) {
            return response()->json(['message' => 'Unauthorized'], 403);
        }

        $targetData = $request->validated();

        $target = $studyPlan->targets()->create([
            'target_type' => $targetData['target_type'],
            'course_id' => $targetData['course_id'] ?? null,
            'chapter_id' => $targetData['chapter_id'] ?? null,
            'topic_id' => $targetData['topic_id'] ?? null,
            'sub_topic_id' => $targetData['sub_topic_id'] ?? null,
        ]);

        $target->load(['course', 'chapter', 'topic', 'subTopic']);

        return response()->json([
            'message' => 'Study plan target created successfully.',
            'data' => new \App\Http\Resources\StudyPlanTargetResource($target)
        ], 201);
    }

    public function destroy($id)
    {
        $target = \App\Models\StudyPlanTarget::findOrFail($id);
        
        $studyPlan = $target->studyPlan;
        if (auth()->user()->role?->slug === 'student' && $studyPlan->student_id !== auth()->id()) {
            return response()->json(['message' => 'Unauthorized'], 403);
        }

        $target->delete();

        return response()->json(['message' => 'Study plan target deleted successfully.']);
    }
}
