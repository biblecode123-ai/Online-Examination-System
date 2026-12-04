<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\Exam;
use App\Models\ExamCategory;
use App\Models\Role;
use App\Models\TeacherStudent;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Covers the teacher flows the CMS drives:
 *
 *  - POST /api/teacher/exams      — Real Exam category only, password required,
 *    and the resulting exam must be visible to students on GET /api/v1/exams
 *    (audience=public; Exam's legacy is_premium=true default used to turn it
 *    into audience=premium and hide it from the Online Examination System).
 *  - POST /api/teacher/students   — creates a login account for the Online
 *    Examination System, persisting the department the teacher picked (without
 *    it CheckDepartmentAccess answers DEPARTMENT_REQUIRED for every exam).
 */
class TeacherExamAndStudentCreationTest extends TestCase
{
    use RefreshDatabase;

    private User $teacher;
    private ExamCategory $realExamCategory;
    private ExamCategory $quizCategory;
    private Department $department;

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

        $this->quizCategory = ExamCategory::factory()->create([
            'name' => 'Quiz',
            'slug' => 'quiz',
            'is_real_exam' => false,
        ]);

        $this->department = Department::factory()->create();
    }

    private function validExamPayload(array $overrides = []): array
    {
        return array_merge([
            'exam_title' => 'Real Exam Created By Teacher',
            'category_id' => $this->realExamCategory->id,
            'department_id' => $this->department->id,
            'password' => 'exam-secret',
            'total_time' => 60,
            'passing_percentage' => 50,
            'description' => 'End-of-term real exam',
        ], $overrides);
    }

    public function test_teacher_creates_real_exam_visible_to_students()
    {
        $response = $this->actingAs($this->teacher, 'sanctum')
            ->postJson('/api/teacher/exams', $this->validExamPayload());

        $response->assertStatus(201);

        $exam = Exam::where('exam_title', 'Real Exam Created By Teacher')->firstOrFail();

        $this->assertSame($this->teacher->id, $exam->created_by);
        $this->assertSame($this->department->id, $exam->department_id);
        $this->assertSame('End-of-term real exam', $exam->description);
        $this->assertSame(50, (int) $exam->passing_percentage);

        // The Online Examination System reads GET /api/v1/exams, which filters
        // on audience: 'premium' rows are invisible to ordinary students.
        $this->assertSame('public', $exam->audience);
        $this->assertFalse((bool) $exam->is_premium);
        $this->assertTrue((bool) $exam->is_active);
    }

    public function test_teacher_cannot_create_exam_outside_real_exam_category()
    {
        $response = $this->actingAs($this->teacher, 'sanctum')
            ->postJson('/api/teacher/exams', $this->validExamPayload([
                'category_id' => $this->quizCategory->id,
            ]));

        $response->assertStatus(422);
        $this->assertStringContainsString('Real Exam category', $response->json('message'));
        $this->assertSame(0, Exam::count());
    }

    public function test_real_exam_created_by_teacher_requires_password()
    {
        $response = $this->actingAs($this->teacher, 'sanctum')
            ->postJson('/api/teacher/exams', $this->validExamPayload(['password' => '']));

        $response->assertStatus(422);
        $this->assertSame(0, Exam::count());
    }

    public function test_teacher_registers_student_with_department_for_exam_login()
    {
        $response = $this->actingAs($this->teacher, 'sanctum')
            ->postJson('/api/teacher/students', [
                'name' => 'Exam Student',
                'email' => 'exam.student.' . uniqid() . '@example.com',
                'password' => 'secret123',
                'department_id' => $this->department->id,
            ]);

        $response->assertStatus(201);

        $student = User::where('email', $response->json('student.email'))->firstOrFail();

        $this->assertSame('student', $student->role);
        $this->assertSame($this->department->id, $student->department_id);
        $this->assertTrue($student->is_active);

        $this->assertSame(1, TeacherStudent::where('teacher_id', $this->teacher->id)
            ->where('student_id', $student->id)
            ->count());
    }

    public function test_teacher_registration_rejects_unknown_department()
    {
        $response = $this->actingAs($this->teacher, 'sanctum')
            ->postJson('/api/teacher/students', [
                'name' => 'Bad Department Student',
                'email' => 'bad.department.' . uniqid() . '@example.com',
                'password' => 'secret123',
                'department_id' => 999999,
            ]);

        $response->assertStatus(422);
        $this->assertSame(0, User::where('email', 'bad.department')->count());
    }
}
