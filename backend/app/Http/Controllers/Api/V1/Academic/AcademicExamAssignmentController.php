<?php

namespace App\Http\Controllers\Api\V1\Academic;

use App\Http\Controllers\Controller;
use App\Models\Exam;
use App\Models\ExamStudent;
use App\Services\AcademicOrganizationService as S;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class AcademicExamAssignmentController extends Controller
{
    public function assign(Request $request, Exam $exam): JsonResponse
    {
        $data = $request->validate([
            'target_type' => 'required|in:all,department,level,section,selected',
            'target_ids' => 'sometimes|array',
            'target_ids.*' => 'integer',
        ]);

        $targetType = $data['target_type'];
        $targetIds = $data['target_ids'] ?? [];

        $userIds = S::resolveEligibleUserIds($targetType, $targetIds);

        DB::transaction(function () use ($exam, $targetType, $targetIds, $userIds) {
            $exam->update([
                'academic_assignment' => [
                    'type' => $targetType,
                    'ids' => $targetIds,
                ],
            ]);

            // Sync exam_students pivot for resolved users
            ExamStudent::where('exam_id', $exam->id)->delete();
            foreach ($userIds as $uid) {
                ExamStudent::create([
                    'exam_id' => $exam->id,
                    'student_id' => $uid,
                    'assigned_by' => auth()->id(),
                    'is_active' => true,
                ]);
            }
        });

        return response()->json([
            'assigned_count' => $userIds->count(),
            'target_type' => $targetType,
        ]);
    }
}
