<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\StudyPlan;
use App\Models\StudyPlanAvailability;
use App\Http\Requests\StoreStudyPlanAvailabilityRequest;
use App\Http\Requests\UpdateStudyPlanAvailabilityRequest;
use App\Http\Resources\StudyPlanAvailabilityResource;

class StudyPlanAvailabilityController extends Controller
{
    public function index($study_plan)
    {
        $studyPlan = StudyPlan::findOrFail($study_plan);
        
        // Ensure the user has access to this study plan
        if (auth()->user()->role === 'student' && $studyPlan->student_id !== auth()->id()) {
            return response()->json(['message' => 'Unauthorized'], 403);
        }

        $availabilities = StudyPlanAvailability::where('study_plan_id', $study_plan)
            ->get();

        return StudyPlanAvailabilityResource::collection($availabilities);
    }

    public function store(StoreStudyPlanAvailabilityRequest $request, $study_plan)
    {
        $studyPlan = StudyPlan::findOrFail($study_plan);

        if (auth()->user()->role === 'student' && $studyPlan->student_id !== auth()->id()) {
            return response()->json(['message' => 'Unauthorized'], 403);
        }

        $availabilitiesData = $request->validated('availabilities');
        $createdAvailabilities = [];

        foreach ($availabilitiesData as $data) {
            $createdAvailabilities[] = $studyPlan->availabilities()->create([
                'day_of_week' => $data['day_of_week'],
                'start_time' => $data['start_time'],
                'end_time' => $data['end_time'],
            ]);
        }

        $studyPlan->load('availabilities');

        return response()->json([
            'message' => 'Study plan availabilities created successfully.',
            'availabilities' => StudyPlanAvailabilityResource::collection($createdAvailabilities)
        ], 201);
    }

    public function update(UpdateStudyPlanAvailabilityRequest $request, $id)
    {
        $availability = StudyPlanAvailability::findOrFail($id);
        
        $studyPlan = $availability->studyPlan;
        if (auth()->user()->role === 'student' && $studyPlan->student_id !== auth()->id()) {
            return response()->json(['message' => 'Unauthorized'], 403);
        }

        $availability->update($request->validated());

        return response()->json([
            'message' => 'Study plan availability updated successfully.',
            'data' => new StudyPlanAvailabilityResource($availability)
        ]);
    }

    public function destroy($id)
    {
        $availability = StudyPlanAvailability::findOrFail($id);
        
        $studyPlan = $availability->studyPlan;
        if (auth()->user()->role === 'student' && $studyPlan->student_id !== auth()->id()) {
            return response()->json(['message' => 'Unauthorized'], 403);
        }

        $availability->delete();

        return response()->json(['message' => 'Study plan availability deleted successfully.']);
    }
}
