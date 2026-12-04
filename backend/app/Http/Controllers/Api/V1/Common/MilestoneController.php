<?php

namespace App\Http\Controllers\Api\V1\Common;

use App\Http\Controllers\Api\V1\BaseController;
use App\Http\Resources\MilestoneResource;
use App\Models\Milestone;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class MilestoneController extends BaseController
{
    /**
     * Display a listing of the resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function index()
    {
        $milestones = Milestone::with('encoder')->orderBy('created_at', 'desc')->paginate(10);
        return MilestoneResource::collection($milestones);
    }

    /**
     * Store a newly created resource in storage.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return \Illuminate\Http\Response
     */
    public function store(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'encoder_id' => 'required|exists:users,id',
            'title' => 'required|string|max:255',
            'description' => 'nullable|string',
            'target_type' => 'required|in:questions,exams,quizzes,scholarships',
            'target_count' => 'required|integer|min:1',
            'period_start' => 'nullable|date',
            'period_end' => 'nullable|date|after_or_equal:period_start',
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }

        $milestone = Milestone::create($request->all());
        $milestone->load('encoder');

        return new MilestoneResource($milestone);
    }

    /**
     * Display the specified resource.
     *
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function show($id)
    {
        $milestone = Milestone::with('encoder')->findOrFail($id);
        return new MilestoneResource($milestone);
    }

    /**
     * Update the specified resource in storage.
     *
     * @param  \Illuminate\Http\Request  $request
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function update(Request $request, $id)
    {
        $milestone = Milestone::findOrFail($id);

        $validator = Validator::make($request->all(), [
            'encoder_id' => 'sometimes|required|exists:users,id',
            'title' => 'sometimes|required|string|max:255',
            'description' => 'nullable|string',
            'target_type' => 'sometimes|required|in:questions,exams,quizzes,scholarships',
            'target_count' => 'sometimes|required|integer|min:1',
            'period_start' => 'sometimes|nullable|date',
            'period_end' => 'sometimes|nullable|date|after_or_equal:period_start',
            'status' => 'sometimes|required|in:active,completed,failed',
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }

        $milestone->update($request->all());
        $milestone->load('encoder');

        return new MilestoneResource($milestone);
    }

    /**
     * Remove the specified resource from storage.
     *
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function destroy($id)
    {
        $milestone = Milestone::findOrFail($id);
        $milestone->delete();

        return response()->json(['message' => 'Milestone deleted successfully']);
    }

    /**
     * Get milestones for a specific encoder.
     */
    public function getByEncoder($encoderId)
    {
        $milestones = Milestone::where('encoder_id', $encoderId)
            ->with('encoder')
            ->orderBy('created_at', 'desc')
            ->paginate(10);

        return MilestoneResource::collection($milestones);
    }
}
