<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\Exam;
use App\Models\ExamCategory;
use App\Models\ExamStudent;
use App\Models\Role;
use App\Models\TeacherStudent;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Covers the teacher exam rules the CMS drives:
 *
 *  - POST /api/teacher/exams requires a department and only accepts a
 *    department the teacher is allowed to teach (the departments of their own
 *    students, matched by id or by name, because the same department exists
 *    once per exam category).
 *  - POST /api/teacher/exams/{id}/assign-students only assigns students of
 *    the teacher's own list and of the exam's department, and never creates a
 *    duplicate assignment.
 */
class TeacherExamDepartmentAndAssignmentTest extends TestCase
{
    use RefreshDatabase;

    private User $teacher;
    private ExamCategory $realExamCategory;
    private ExamCategory $otherCategory;
    private Department $realExamDepartment;
    private Department $otherDepartment;

    protected function setUp(): void
    {
        parent::setUp();

        Role::firstOrCreate(['slug' => 'teacher'], ['name' => 'Teacher', 'description' => 'Teacher']);
        Role::firstOrCreate(['slug' => 'student'], ['name' => 'Student', 'description' => 'Student']);

        $this->teacher = User::factory()->create([
            'role_id' => Role::where('slug', 'teacher')->value('id'),
        ]);

        $this->realExamCategory = ExamCategory::factory()->create([
            'name' => 'Real Exam',
            'slug' => 'real-exam',
            'is_real_exam' => true,
        ]);

        $this->otherCategory = ExamCategory::factory()->create([
            'name' => 'Study Test',
            'slug' => 'study-test',
            'is_real_exam' => false,
        ]);

        $this->realExamDepartment = Department::factory()->create([
            'name' => 'Computer Science',
            'exam_category_id' => $this->realExamCategory->id,
        ]);

        $this->otherDepartment = Department::factory()->create([
            'name' => 'Mechanical Engineering',
            'exam_category_id' => $this->otherCategory->id,
        ]);
    }

    private function validExamPayload(array $overrides = []): array
    {
        return array_merge([
            'exam_title' => 'Department Real Exam',
            'category_id' => $this->realExamCategory->id,
            'department_id' => $this->realExamDepartment->id,
            'password' => 'exam-secret',
            'total_time' => 45,
            'passing_percentage' => 50,
        ], $overrides);
    }

    private function createStudent(string $name, ?Department $department): User
    {
        $student = User::factory()->create([
            'role_id' => Role::where('slug', 'student')->value('id'),
            'name' => $name,
            'department_id' => $department?->id,
        ]);

        TeacherStudent::create([
            'teacher_id' => $this->teacher->id,
            'student_id' => $student->id,
        ]);

        return $student;
    }

    public function test_teacher_exam_requires_a_department()
    {
        $payload = $this->validExamPayload();
        unset($payload['department_id']);

        $response = $this->actingAs($this->teacher, 'sanctum')
            ->postJson('/api/teacher/exams', $payload);

        $response->assertStatus(422);
        $response->assertJsonValidationErrors('department_id');
        $this->assertSame(0, Exam::count());
    }

    public function test_teacher_exam_rejects_a_department_outside_the_exam_category()
    {
        $response = $this->actingAs($this->teacher, 'sanctum')
            ->postJson('/api/teacher/exams', $this->validExamPayload([
                'department_id' => $this->otherDepartment->id,
            ]));

        $response->assertStatus(422);
        $this->assertSame(0, Exam::count());
    }

    public function test_teacher_creates_an_exam_for_the_department_of_their_students()
    {
        // The student sits in the "Computer Science" department of another
        // category — the teacher may still teach that department by name.
        $legacyDepartment = Department::factory()->create([
            'name' => 'Computer Science',
            'exam_category_id' => $this->otherCategory->id,
        ]);

        $this->createStudent('Alice', $legacyDepartment);

        $response = $this->actingAs($this->teacher, 'sanctum')
            ->postJson('/api/teacher/exams', $this->validExamPayload());

        $response->assertStatus(201);
        $this->assertSame(
            $this->realExamDepartment->id,
            (int) Exam::where('exam_title', 'Department Real Exam')->value('department_id')
        );
    }

    public function test_teacher_cannot_create_an_exam_for_a_department_they_do_not_teach()
    {
        $this->createStudent('Alice', $this->realExamDepartment);

        $response = $this->actingAs($this->teacher, 'sanctum')
            ->postJson('/api/teacher/exams', $this->validExamPayload([
                'department_id' => $this->otherDepartment->id,
            ]));

        $response->assertStatus(403);
        $this->assertSame(0, Exam::count());
    }

    public function test_teacher_can_move_their_own_exam_to_their_department()
    {
        $this->createStudent('Alice', $this->realExamDepartment);

        $exam = Exam::factory()->create([
            'created_by' => $this->teacher->id,
            'category_id' => $this->realExamCategory->id,
            'department_id' => $this->realExamDepartment->id,
            'exam_title' => 'Existing Real Exam',
        ]);

        $response = $this->actingAs($this->teacher, 'sanctum')
            ->putJson('/api/teacher/exams/' . $exam->id, [
                'exam_title' => 'Renamed Real Exam',
                'category_id' => $this->realExamCategory->id,
                'department_id' => $this->realExamDepartment->id,
            ]);

        $response->assertStatus(200);
        $this->assertSame('Renamed Real Exam', $exam->fresh()->exam_title);
    }

    public function test_teacher_update_rejects_a_department_they_do_not_teach()
    {
        $this->createStudent('Alice', $this->realExamDepartment);

        $exam = Exam::factory()->create([
            'created_by' => $this->teacher->id,
            'category_id' => $this->realExamCategory->id,
            'department_id' => $this->realExamDepartment->id,
            'exam_title' => 'Existing Real Exam',
        ]);

        $response = $this->actingAs($this->teacher, 'sanctum')
            ->putJson('/api/teacher/exams/' . $exam->id, [
                'exam_title' => 'Renamed Real Exam',
                'category_id' => $this->realExamCategory->id,
                'department_id' => $this->otherDepartment->id,
            ]);

        $response->assertStatus(403);
        $this->assertSame('Existing Real Exam', $exam->fresh()->exam_title);
    }

    public function test_assignment_skips_students_from_another_department()
    {
        $student = $this->createStudent('Alice', $this->realExamDepartment);
        $other = $this->createStudent('Bob', $this->otherDepartment);

        $exam = Exam::factory()->create([
            'created_by' => $this->teacher->id,
            'category_id' => $this->realExamCategory->id,
            'department_id' => $this->realExamDepartment->id,
            'exam_title' => 'Department Real Exam',
        ]);

        $response = $this->actingAs($this->teacher, 'sanctum')
            ->postJson('/api/teacher/exams/' . $exam->id . '/assign-students', [
                'student_ids' => [$student->id, $other->id],
            ]);

        $response->assertStatus(200);
        $this->assertSame(1, $response->json('assigned_count'));
        $this->assertSame(1, $response->json('skipped_count'));
        $this->assertSame(1, ExamStudent::where('exam_id', $exam->id)->count());
        $this->assertNotNull(ExamStudent::where('exam_id', $exam->id)
            ->where('student_id', $student->id)
            ->first());
    }

    public function test_assignment_skips_students_that_are_not_on_the_teacher_list()
    {
        $exam = Exam::factory()->create([
            'created_by' => $this->teacher->id,
            'category_id' => $this->realExamCategory->id,
            'department_id' => $this->realExamDepartment->id,
            'exam_title' => 'Department Real Exam',
        ]);

        $stranger = User::factory()->create([
            'role_id' => Role::where('slug', 'student')->value('id'),
            'department_id' => $this->realExamDepartment->id,
        ]);

        $response = $this->actingAs($this->teacher, 'sanctum')
            ->postJson('/api/teacher/exams/' . $exam->id . '/assign-students', [
                'student_ids' => [$stranger->id],
            ]);

        $response->assertStatus(200);
        $this->assertSame(0, $response->json('assigned_count'));
        $this->assertSame(0, ExamStudent::where('exam_id', $exam->id)->count());
    }

    public function test_assignment_never_creates_a_duplicate()
    {
        $student = $this->createStudent('Alice', $this->realExamDepartment);

        $exam = Exam::factory()->create([
            'created_by' => $this->teacher->id,
            'category_id' => $this->realExamCategory->id,
            'department_id' => $this->realExamDepartment->id,
            'exam_title' => 'Department Real Exam',
        ]);

        $this->actingAs($this->teacher, 'sanctum')
            ->postJson('/api/teacher/exams/' . $exam->id . '/assign-students', [
                'student_ids' => [$student->id],
            ])
            ->assertStatus(200);

        $second = $this->actingAs($this->teacher, 'sanctum')
            ->postJson('/api/teacher/exams/' . $exam->id . '/assign-students', [
                'student_ids' => [$student->id],
            ]);

        $second->assertStatus(200);
        $this->assertSame(0, $second->json('assigned_count'));
        $this->assertSame(1, $second->json('skipped_count'));
        $this->assertSame(1, ExamStudent::where('exam_id', $exam->id)->count());
    }

    public function test_teacher_cannot_assign_students_to_somebody_elses_exam()
    {
        $student = $this->createStudent('Alice', $this->realExamDepartment);

        $otherTeacher = User::factory()->create([
            'role_id' => Role::where('slug', 'teacher')->value('id'),
        ]);

        $exam = Exam::factory()->create([
            'created_by' => $otherTeacher->id,
            'category_id' => $this->realExamCategory->id,
            'department_id' => $this->realExamDepartment->id,
            'exam_title' => 'Somebody Elses Exam',
        ]);

        $response = $this->actingAs($this->teacher, 'sanctum')
            ->postJson('/api/teacher/exams/' . $exam->id . '/assign-students', [
                'student_ids' => [$student->id],
            ]);

        $response->assertStatus(404);
        $this->assertSame(0, ExamStudent::where('exam_id', $exam->id)->count());
    }
}
