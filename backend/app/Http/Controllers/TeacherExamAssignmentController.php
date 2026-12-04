<?php

namespace App\Http\Controllers;

use App\Models\Department;
use App\Models\Exam;
use App\Models\ExamStudent;
use App\Models\TeacherStudent;
use App\Models\User;
use Illuminate\Http\Request;

class TeacherExamAssignmentController extends Controller
{
    /**
     * Assign students to an exam.
     */
    public function assignStudents(Request $request, $examId)
    {
        $teacher = $request->user();

        $exam = Exam::where('id', $examId)
            ->where('created_by', $teacher->id)
            ->firstOrFail();

        $validated = $request->validate([
            'student_ids' => 'required|array|min:1',
            'student_ids.*' => 'exists:users,id',
        ]);

        // Verify all students belong to this teacher
        $teacherStudentIds = TeacherStudent::where('teacher_id', $teacher->id)
            ->pluck('student_id')
            ->toArray();

        $assigned = [];
        $skipped = [];

        // A department-scoped exam may only be assigned to students of that
        // department (matched by id or by name, because the same department
        // exists once per exam category).
        $examDepartment = $exam->department_id ? Department::find($exam->department_id) : null;
        $examDepartmentName = $examDepartment
            ? mb_strtolower(trim((string) $examDepartment->name))
            : null;

        foreach ($validated['student_ids'] as $studentId) {
            if (!in_array($studentId, $teacherStudentIds)) {
                $skipped[] = ['student_id' => $studentId, 'reason' => 'Student not in your student list'];
                continue;
            }

            if ($examDepartmentName !== null) {
                $student = User::find($studentId);
                $studentDepartment = $student && $student->department_id
                    ? Department::find($student->department_id)
                    : null;

                $studentDepartmentName = $studentDepartment
                    ? mb_strtolower(trim((string) $studentDepartment->name))
                    : null;

                $sameDepartment = $studentDepartment
                    && ((int) $studentDepartment->id === (int) $examDepartment->id
                        || $studentDepartmentName === $examDepartmentName);

                // Students without a department cannot be proven to belong to
                // another one, so they stay assignable.
                if ($studentDepartment && ! $sameDepartment) {
                    $skipped[] = [
                        'student_id' => $studentId,
                        'reason' => 'Student belongs to another department',
                    ];
                    continue;
                }
            }

            $existing = ExamStudent::where('exam_id', $exam->id)
                ->where('student_id', $studentId)
                ->first();

            if ($existing) {
                if (!$existing->is_active) {
                    $existing->update(['is_active' => true]);
                    $assigned[] = $studentId;
                } else {
                    $skipped[] = ['student_id' => $studentId, 'reason' => 'Already assigned'];
                }
                continue;
            }

            ExamStudent::create([
                'exam_id' => $exam->id,
                'student_id' => $studentId,
                'assigned_by' => $teacher->id,
                'is_active' => true,
            ]);

            $assigned[] = $studentId;
        }

        return response()->json([
            'message' => 'Assignment completed',
            'assigned_count' => count($assigned),
            'skipped_count' => count($skipped),
            'assigned' => $assigned,
            'skipped' => $skipped,
        ]);
    }

    /**
     * List students assigned to an exam.
     */
    public function getAssignedStudents(Request $request, $examId)
    {
        $teacher = $request->user();

        $exam = Exam::where('id', $examId)
            ->where('created_by', $teacher->id)
            ->firstOrFail();

        $assignments = ExamStudent::where('exam_id', $exam->id)
            ->where('is_active', true)
            ->with(['student:id,name,email,phone_number,avatar,is_active'])
            ->paginate(10);

        return response()->json([
            'exam' => $exam->only(['id', 'exam_title', 'total_time']),
            'assigned_students' => $assignments,
            'total_assigned' => $assignments->total(),
        ]);
    }

    /**
     * Unassign a student from an exam.
     */
    public function unassignStudent(Request $request, $examId, $studentId)
    {
        $teacher = $request->user();

        $exam = Exam::where('id', $examId)
            ->where('created_by', $teacher->id)
            ->firstOrFail();

        $assignment = ExamStudent::where('exam_id', $exam->id)
            ->where('student_id', $studentId)
            ->first();

        if (!$assignment) {
            return response()->json(['message' => 'Student is not assigned to this exam'], 404);
        }

        $assignment->update(['is_active' => false]);

        return response()->json(['message' => 'Student unassigned from exam']);
    }

    /**
     * Get all exams assigned to a specific student.
     */
    public function getStudentExams(Request $request, $studentId)
    {
        $teacher = $request->user();

        // Verify student belongs to this teacher
        $isTeacherStudent = TeacherStudent::where('teacher_id', $teacher->id)
            ->where('student_id', $studentId)
            ->exists();

        if (!$isTeacherStudent) {
            return response()->json(['message' => 'Student not in your list'], 404);
        }

        $assignments = ExamStudent::where('student_id', $studentId)
            ->where('is_active', true)
            ->with(['exam:id,exam_title,total_time,is_active,category_id', 'exam.category:id,name'])
            ->withCount(['exam:id'])
            ->paginate(10);

        return response()->json([
            'student_id' => $studentId,
            'assigned_exams' => $assignments,
        ]);
    }

    /**
     * Bulk assign all teacher's students to an exam.
     */
    public function assignAllStudents(Request $request, $examId)
    {
        $teacher = $request->user();

        $exam = Exam::where('id', $examId)
            ->where('created_by', $teacher->id)
            ->firstOrFail();

        $studentIds = TeacherStudent::where('teacher_id', $teacher->id)
            ->pluck('student_id')
            ->toArray();

        $assigned = 0;

        // Only students of the exam's department are eligible.
        $examDepartment = $exam->department_id ? Department::find($exam->department_id) : null;
        $examDepartmentName = $examDepartment
            ? mb_strtolower(trim((string) $examDepartment->name))
            : null;

        if ($examDepartmentName !== null) {
            $studentIds = array_values(array_filter($studentIds, function ($studentId) use ($examDepartment, $examDepartmentName) {
                $student = User::find($studentId);
                $studentDepartment = $student && $student->department_id
                    ? Department::find($student->department_id)
                    : null;

                if (! $studentDepartment) {
                    return true;
                }

                return (int) $studentDepartment->id === (int) $examDepartment->id
                    || mb_strtolower(trim((string) $studentDepartment->name)) === $examDepartmentName;
            }));
        }

        foreach ($studentIds as $studentId) {
            $existing = ExamStudent::where('exam_id', $exam->id)
                ->where('student_id', $studentId)
                ->first();

            if (!$existing) {
                ExamStudent::create([
                    'exam_id' => $exam->id,
                    'student_id' => $studentId,
                    'assigned_by' => $teacher->id,
                    'is_active' => true,
                ]);
                $assigned++;
            } elseif (!$existing->is_active) {
                $existing->update(['is_active' => true]);
                $assigned++;
            }
        }

        return response()->json([
            'message' => 'All students assigned to exam',
            'total_students' => count($studentIds),
            'newly_assigned' => $assigned,
        ]);
    }
}
