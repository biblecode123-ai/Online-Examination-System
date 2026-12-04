<?php

namespace App\Http\Controllers\Api\V1\Academic;

use App\Http\Controllers\Controller;
use App\Models\AcademicLevel;
use App\Models\AcademicSection;
use App\Models\EnrollmentHistory;
use App\Models\StudentEnrollment;
use App\Models\User;
use App\Services\AcademicOrganizationService as S;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class StudentEnrollmentController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $query = StudentEnrollment::with(['user', 'department', 'academicLevel', 'section']);

        if ($request->filled('user_id')) {
            $query->where('user_id', $request->user_id);
        }
        if ($request->filled('department_id')) {
            $query->where('department_id', $request->department_id);
        }
        if ($request->filled('academic_level_id')) {
            $query->where('academic_level_id', $request->academic_level_id);
        }
        if ($request->filled('academic_section_id')) {
            $query->where('academic_section_id', $request->academic_section_id);
        }
        if ($request->filled('enrollment_status')) {
            $query->where('enrollment_status', $request->enrollment_status);
        }

        return response()->json($query->paginate($request->get('per_page', 50)));
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'user_id' => 'required|exists:users,id',
            'department_id' => 'nullable|exists:departments,id',
            'academic_level_id' => 'nullable|exists:academic_levels,id',
            'academic_section_id' => 'nullable|exists:academic_sections,id',
            'academic_year' => 'nullable|string|max:255',
            'enrollment_status' => 'sometimes|string|max:30',
            'start_date' => 'nullable|date',
        ]);

        $user = User::findOrFail($data['user_id']);

        // Prevent duplicate active enrollment in same structure unless multiple allowed
        if (! S::multipleEnrollmentsAllowed()) {
            $existing = StudentEnrollment::where('user_id', $user->id)
                ->where('enrollment_status', 'active')
                ->where('department_id', $data['department_id'] ?? null)
                ->where('academic_level_id', $data['academic_level_id'] ?? null)
                ->exists();
            if ($existing) {
                return response()->json(['message' => 'Student already has an active enrollment in this structure.'], 422);
            }
        }

        // Section capacity check
        if (! empty($data['academic_section_id'])) {
            $section = AcademicSection::findOrFail($data['academic_section_id']);
            if (! $section->hasCapacity()) {
                return response()->json(['message' => 'Section is at full capacity.'], 422);
            }
        }

        // Calendar year requirement
        $req = S::calendarYearRequirement();
        if ($req === 'required' && empty($data['academic_year'])) {
            return response()->json(['message' => 'Academic calendar year is required.'], 422);
        }
        if ($req === 'not_applicable') {
            $data['academic_year'] = null;
        }

        $enrollment = StudentEnrollment::create(array_merge($data, [
            'enrollment_status' => $data['enrollment_status'] ?? 'active',
            'start_date' => $data['start_date'] ?? now()->toDateString(),
        ]));

        EnrollmentHistory::create([
            'user_id' => $user->id,
            'to_department_id' => $enrollment->department_id,
            'to_academic_level_id' => $enrollment->academic_level_id,
            'to_academic_section_id' => $enrollment->academic_section_id,
            'to_academic_year' => $enrollment->academic_year,
            'action_type' => 'enrollment',
            'effective_date' => $enrollment->start_date,
            'authorized_by' => auth()->id(),
        ]);

        return response()->json($enrollment->load(['user', 'department', 'academicLevel', 'section']), 201);
    }

    public function bulkEnroll(Request $request): JsonResponse
    {
        $data = $request->validate([
            'user_ids' => 'required|array|min:1',
            'user_ids.*' => 'integer|exists:users,id',
            'department_id' => 'nullable|exists:departments,id',
            'academic_level_id' => 'nullable|exists:academic_levels,id',
            'academic_section_id' => 'nullable|exists:academic_sections,id',
            'academic_year' => 'nullable|string|max:255',
            'start_date' => 'nullable|date',
        ]);

        $created = 0;
        DB::transaction(function () use ($data, &$created) {
            foreach ($data['user_ids'] as $uid) {
                $exists = StudentEnrollment::where('user_id', $uid)
                    ->where('enrollment_status', 'active')
                    ->where('department_id', $data['department_id'] ?? null)
                    ->where('academic_level_id', $data['academic_level_id'] ?? null)
                    ->exists();
                if ($exists && ! S::multipleEnrollmentsAllowed()) {
                    continue;
                }
                StudentEnrollment::create([
                    'user_id' => $uid,
                    'department_id' => $data['department_id'] ?? null,
                    'academic_level_id' => $data['academic_level_id'] ?? null,
                    'academic_section_id' => $data['academic_section_id'] ?? null,
                    'academic_year' => $data['academic_year'] ?? null,
                    'enrollment_status' => 'active',
                    'start_date' => $data['start_date'] ?? now()->toDateString(),
                ]);
                $created++;
            }
        });

        return response()->json(['created' => $created]);
    }

    public function transfer(Request $request, StudentEnrollment $enrollment): JsonResponse
    {
        if (! S::transfersEnabled()) {
            return response()->json(['message' => 'Transfers are disabled.'], 403);
        }

        $data = $request->validate([
            'to_department_id' => 'nullable|exists:departments,id',
            'to_academic_level_id' => 'nullable|exists:academic_levels,id',
            'to_academic_section_id' => 'nullable|exists:academic_sections,id',
            'to_academic_year' => 'nullable|string|max:255',
            'reason' => 'nullable|string|max:500',
            'effective_date' => 'nullable|date',
        ]);

        DB::transaction(function () use ($enrollment, $data) {
            $from = [
                'department_id' => $enrollment->department_id,
                'academic_level_id' => $enrollment->academic_level_id,
                'academic_section_id' => $enrollment->academic_section_id,
                'academic_year' => $enrollment->academic_year,
            ];

            $enrollment->update([
                'department_id' => $data['to_department_id'] ?? $enrollment->department_id,
                'academic_level_id' => $data['to_academic_level_id'] ?? $enrollment->academic_level_id,
                'academic_section_id' => $data['to_academic_section_id'] ?? $enrollment->academic_section_id,
                'academic_year' => array_key_exists('to_academic_year', $data) ? $data['to_academic_year'] : $enrollment->academic_year,
            ]);

            EnrollmentHistory::create([
                'user_id' => $enrollment->user_id,
                'from_department_id' => $from['department_id'],
                'from_academic_level_id' => $from['academic_level_id'],
                'from_academic_section_id' => $from['academic_section_id'],
                'from_academic_year' => $from['academic_year'],
                'to_department_id' => $enrollment->department_id,
                'to_academic_level_id' => $enrollment->academic_level_id,
                'to_academic_section_id' => $enrollment->academic_section_id,
                'to_academic_year' => $enrollment->academic_year,
                'action_type' => 'transfer',
                'reason' => $data['reason'] ?? null,
                'effective_date' => $data['effective_date'] ?? now()->toDateString(),
                'authorized_by' => auth()->id(),
            ]);
        });

        return response()->json($enrollment->fresh()->load(['user', 'department', 'academicLevel', 'section']));
    }

    public function promote(Request $request, StudentEnrollment $enrollment): JsonResponse
    {
        if (! S::promotionsEnabled()) {
            return response()->json(['message' => 'Promotions are disabled.'], 403);
        }

        $data = $request->validate([
            'to_department_id' => 'nullable|exists:departments,id',
            'to_academic_level_id' => 'required|exists:academic_levels,id',
            'to_academic_section_id' => 'nullable|exists:academic_sections,id',
            'to_academic_year' => 'nullable|string|max:255',
            'reason' => 'nullable|string|max:500',
            'effective_date' => 'nullable|date',
        ]);

        DB::transaction(function () use ($enrollment, $data) {
            // Mark current enrollment completed
            $enrollment->update([
                'enrollment_status' => 'completed',
                'end_date' => $data['effective_date'] ?? now()->toDateString(),
            ]);

            $newEnrollment = StudentEnrollment::create([
                'user_id' => $enrollment->user_id,
                'department_id' => $data['to_department_id'] ?? $enrollment->department_id,
                'academic_level_id' => $data['to_academic_level_id'],
                'academic_section_id' => $data['to_academic_section_id'] ?? null,
                'academic_year' => $data['to_academic_year'] ?? $enrollment->academic_year,
                'enrollment_status' => 'active',
                'start_date' => $data['effective_date'] ?? now()->toDateString(),
            ]);

            EnrollmentHistory::create([
                'user_id' => $enrollment->user_id,
                'from_department_id' => $enrollment->department_id,
                'from_academic_level_id' => $enrollment->academic_level_id,
                'from_academic_section_id' => $enrollment->academic_section_id,
                'from_academic_year' => $enrollment->academic_year,
                'to_department_id' => $newEnrollment->department_id,
                'to_academic_level_id' => $newEnrollment->academic_level_id,
                'to_academic_section_id' => $newEnrollment->academic_section_id,
                'to_academic_year' => $newEnrollment->academic_year,
                'action_type' => 'promotion',
                'reason' => $data['reason'] ?? null,
                'effective_date' => $newEnrollment->start_date,
                'authorized_by' => auth()->id(),
            ]);
        });

        return response()->json(['message' => 'Student promoted.']);
    }

    public function history(Request $request, User $user): JsonResponse
    {
        $history = EnrollmentHistory::where('user_id', $user->id)
            ->with(['authorizedBy'])
            ->orderByDesc('created_at')
            ->get();

        return response()->json($history);
    }

    public function destroy(StudentEnrollment $enrollment): JsonResponse
    {
        $enrollment->delete();
        return response()->json(['message' => 'Enrollment removed.']);
    }
}
