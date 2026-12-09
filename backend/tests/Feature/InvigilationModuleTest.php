<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\Exam;
use App\Models\ExamAttendance;
use App\Models\ExamCategory;
use App\Models\ExamIncident;
use App\Models\ExamInvigilator;
use App\Models\ExamInvigilatorReport;
use App\Models\ExamStudent;
use App\Models\Notification;
use App\Models\Role;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Invigilator management and examination supervision module.
 *
 * Covers assignment, acceptance, authorization, attendance, incidents and
 * evidence, supervision reports, review, acknowledgement and conflict checks.
 */
class InvigilationModuleTest extends TestCase
{
    use RefreshDatabase;

    /**
     * The project's existing migrations cannot drop foreign keys on SQLite, so
     * the suite runs on MySQL. Skip cleanly elsewhere (same guard as the
     * existing RealExamModeTest).
     */
    public function refreshDatabase(): void
    {
        try {
            $this->beforeRefreshingDatabase();
            $this->usingInMemoryDatabase()
                ? $this->refreshInMemoryDatabase()
                : $this->refreshTestDatabase();
            $this->afterRefreshingDatabase();
        } catch (QueryException) {
            $this->markTestSkipped('Migrations not compatible with '.DB::getDriverName().' — requires MySQL');
        } catch (\BadMethodCallException) {
            $this->markTestSkipped('SQLite cannot drop foreign keys during migrations — requires MySQL');
        }
    }

    private Department $department;

    private User $creator;

    private User $invigilator;

    private User $outsider;

    private User $admin;

    private Exam $exam;

    protected function setUp(): void
    {
        parent::setUp();

        foreach (['admin', 'teacher', 'student'] as $slug) {
            Role::firstOrCreate(['slug' => $slug], ['name' => ucfirst($slug), 'description' => ucfirst($slug)]);
        }

        $this->department = Department::factory()->create(['name' => 'Invigilation Dept']);

        $this->creator = $this->makeUser('teacher');
        $this->invigilator = $this->makeUser('teacher');
        $this->outsider = $this->makeUser('teacher');
        $this->admin = $this->makeUser('admin');

        $this->exam = $this->makeExam($this->creator, now()->addHour(), now()->addHours(2));
    }

    private function makeUser(string $role): User
    {
        return User::factory()->create([
            'role_id' => Role::where('slug', $role)->value('id'),
            'department_id' => $this->department->id,
            'is_active' => true,
        ]);
    }

    private function makeExam(User $creator, $start, $end): Exam
    {
        $category = ExamCategory::firstOrCreate(
            ['slug' => 'real-exam'],
            ['name' => 'Real Exam', 'created_at' => now(), 'updated_at' => now()],
        );

        $exam = Exam::create([
            'exam_title' => 'Invigilation Exam '.uniqid(),
            'category_id' => $category->id,
            'department_id' => $this->department->id,
            'total_time' => 60,
            'passing_percentage' => 50,
            'created_by' => $creator->id,
            'is_active' => true,
            'audience' => 'specific',
            'active_from' => $start,
            'active_until' => $end,
        ]);

        $exam->forceFill(['lifecycle_status' => 'ready'])->save();

        return $exam->fresh();
    }

    private function url(string $path): string
    {
        return '/api/v1/invigilation'.$path;
    }

    private function assign(User $actor, array $teacherIds, array $extra = [])
    {
        return $this->actingAs($actor, 'sanctum')->postJson(
            $this->url('/teaching/exams/'.$this->exam->id.'/invigilators'),
            array_merge(['invigilator_ids' => $teacherIds], $extra),
        );
    }

    /* ── assignment ──────────────────────────────────────────── */

    public function test_creator_assigns_an_invigilator_and_the_teacher_is_notified(): void
    {
        $response = $this->assign($this->creator, [$this->invigilator->id]);

        $response->assertOk()->assertJsonPath('success', true);

        $this->assertDatabaseHas('exam_invigilators', [
            'exam_id' => $this->exam->id,
            'teacher_id' => $this->invigilator->id,
            'status' => ExamInvigilator::STATUS_PENDING,
            'role' => ExamInvigilator::ROLE_INVIGILATOR,
            'assigned_by' => $this->creator->id,
        ]);

        $this->assertDatabaseHas('notifications', ['user_id' => $this->invigilator->id]);
    }

    public function test_multiple_invigilators_can_be_assigned_in_one_request(): void
    {
        $second = $this->makeUser('teacher');

        $this->assign($this->creator, [$this->invigilator->id, $second->id], ['lead_id' => $second->id])
            ->assertOk();

        $this->assertSame(2, ExamInvigilator::where('exam_id', $this->exam->id)->count());
        $this->assertSame(
            ExamInvigilator::ROLE_LEAD,
            ExamInvigilator::where('exam_id', $this->exam->id)->where('teacher_id', $second->id)->value('role'),
        );
    }

    public function test_creator_cannot_assign_themselves(): void
    {
        $this->assign($this->creator, [$this->creator->id])->assertStatus(422);

        $this->assertDatabaseCount('exam_invigilators', 0);
    }

    public function test_overlapping_assignment_is_blocked_without_admin_override(): void
    {
        $otherExam = $this->makeExam($this->creator, now()->addMinutes(90), now()->addHours(3));

        ExamInvigilator::create([
            'exam_id' => $otherExam->id,
            'teacher_id' => $this->invigilator->id,
            'assigned_by' => $this->creator->id,
            'role' => ExamInvigilator::ROLE_INVIGILATOR,
            'status' => ExamInvigilator::STATUS_ACCEPTED,
            'assigned_at' => now(),
        ]);

        $response = $this->assign($this->creator, [$this->invigilator->id]);

        $response->assertStatus(422);
        $this->assertArrayHasKey('conflicts', $response->json('errors'));
    }

    public function test_unassigned_teacher_cannot_open_the_supervision_workspace(): void
    {
        $this->assign($this->creator, [$this->invigilator->id])->assertOk();

        $this->actingAs($this->outsider, 'sanctum')
            ->getJson($this->url('/examinations/'.$this->exam->id))
            ->assertStatus(403);
    }

    /* ── acceptance ──────────────────────────────────────────── */

    public function test_invigilator_receives_and_accepts_the_assignment(): void
    {
        $this->assign($this->creator, [$this->invigilator->id])->assertOk();

        $list = $this->actingAs($this->invigilator, 'sanctum')->getJson($this->url('/examinations'))->assertOk();
        $assignmentId = $list->json('data.items.0.assignment_id');

        $this->actingAs($this->invigilator, 'sanctum')
            ->postJson($this->url('/assignments/'.$assignmentId.'/accept'))
            ->assertOk();

        $this->assertDatabaseHas('exam_invigilators', [
            'id' => $assignmentId,
            'status' => ExamInvigilator::STATUS_ACCEPTED,
        ]);
        $this->assertNotNull(ExamInvigilator::find($assignmentId)->accepted_at);
    }

    /* ── attendance ──────────────────────────────────────────── */

    public function test_invigilator_records_and_corrects_student_attendance_without_duplicates(): void
    {
        $student = $this->makeUser('student');
        ExamStudent::create([
            'exam_id' => $this->exam->id,
            'student_id' => $student->id,
            'assigned_by' => $this->creator->id,
            'is_active' => true,
        ]);

        $this->assign($this->creator, [$this->invigilator->id], [])->assertOk();

        $payload = ['records' => [['student_id' => $student->id, 'status' => 'present']]];

        $this->actingAs($this->invigilator, 'sanctum')
            ->postJson($this->url('/examinations/'.$this->exam->id.'/attendance'), $payload)
            ->assertOk();

        $this->assertSame(1, ExamAttendance::where('exam_id', $this->exam->id)->count());

        $this->actingAs($this->invigilator, 'sanctum')
            ->postJson($this->url('/examinations/'.$this->exam->id.'/attendance'), [
                'records' => [['student_id' => $student->id, 'status' => 'late', 'remarks' => 'Arrived late']],
            ])
            ->assertOk();

        $this->assertSame(1, ExamAttendance::where('exam_id', $this->exam->id)->count());
        $this->assertSame('late', ExamAttendance::where('exam_id', $this->exam->id)->value('status'));
        $this->assertDatabaseHas('user_activity_logs', ['activity_type' => 'invigilation.attendance_corrected']);
    }

    public function test_unassigned_teacher_cannot_record_attendance(): void
    {
        $this->actingAs($this->outsider, 'sanctum')
            ->postJson($this->url('/examinations/'.$this->exam->id.'/attendance'), [
                'records' => [['student_id' => $this->outsider->id, 'status' => 'present']],
            ])
            ->assertStatus(403);
    }

    /* ── incidents ───────────────────────────────────────────── */

    public function test_invigilator_reports_an_incident_with_private_evidence(): void
    {
        Storage::fake('local');

        $student = $this->makeUser('student');
        $this->assign($this->creator, [$this->invigilator->id])->assertOk();

        $response = $this->actingAs($this->invigilator, 'sanctum')
            ->post($this->url('/examinations/'.$this->exam->id.'/incidents'), [
                'student_id' => $student->id,
                'incident_type' => 'copying_from_another_student',
                'severity' => 'high',
                'incident_datetime' => now()->subMinutes(10)->toDateTimeString(),
                'description' => 'The student was copying answers from a neighbour.',
                'action_taken' => 'The answer sheet was collected and the student was warned.',
                'evidence' => [UploadedFile::fake()->image('photo.jpg')],
            ], ['Accept' => 'application/json']);

        $response->assertCreated();

        $incident = ExamIncident::firstOrFail();
        $this->assertSame($this->invigilator->id, $incident->invigilator_id);
        $this->assertTrue($incident->is_allegation_only);
        $this->assertSame('submitted', $incident->status);
        $this->assertDatabaseHas('exam_incident_evidence', ['incident_id' => $incident->id]);
        $this->assertStoreHasEvidence($incident->id);
        $this->assertDatabaseHas('notifications', ['user_id' => $this->creator->id]);
    }

    private function assertStoreHasEvidence(int $incidentId): void
    {
        $files = Storage::disk('local')->allFiles('exam-incidents/'.$incidentId);
        $this->assertNotEmpty($files, 'Evidence file was not stored on the private disk.');
    }

    public function test_incident_report_does_not_change_marks_or_results(): void
    {
        $student = $this->makeUser('student');
        $this->assign($this->creator, [$this->invigilator->id])->assertOk();

        $before = ExamAttendance::where('exam_id', $this->exam->id)->count();

        $this->actingAs($this->invigilator, 'sanctum')
            ->postJson($this->url('/examinations/'.$this->exam->id.'/incidents'), [
                'student_id' => $student->id,
                'incident_type' => 'impersonation',
                'incident_datetime' => now()->subMinutes(5)->toDateTimeString(),
                'description' => 'A different person wrote the examination for the student.',
            ])
            ->assertCreated();

        $this->assertSame($before, ExamAttendance::where('exam_id', $this->exam->id)->count());
        $this->assertDatabaseCount('exam_attempts', 0);
        $this->assertNull(ExamIncident::firstOrFail()->decision);
    }

    public function test_creator_reviews_and_forwards_a_serious_incident(): void
    {
        $incident = $this->makeIncident();

        $this->actingAs($this->creator, 'sanctum')
            ->postJson($this->url('/teaching/incidents/'.$incident->id.'/review'), [
                'action' => 'forward',
                'comments' => 'Forwarding to the examination administrator for a decision.',
            ])
            ->assertOk();

        $this->assertSame(ExamIncident::STATUS_FORWARDED, $incident->fresh()->status);
        $this->assertDatabaseHas('exam_incident_reviews', ['incident_id' => $incident->id, 'review_type' => 'forward']);
        $this->assertDatabaseHas('notifications', ['user_id' => $this->admin->id]);
    }

    public function test_unrelated_teacher_cannot_review_an_incident(): void
    {
        $incident = $this->makeIncident();

        $this->actingAs($this->outsider, 'sanctum')
            ->postJson($this->url('/teaching/incidents/'.$incident->id.'/review'), [
                'action' => 'note',
                'comments' => 'Trying to review somebody else\'s incident.',
            ])
            ->assertStatus(404);
    }

    private function makeIncident(): ExamIncident
    {
        return ExamIncident::create([
            'reference' => 'INC-TEST-'.uniqid(),
            'exam_id' => $this->exam->id,
            'invigilator_id' => $this->invigilator->id,
            'incident_type' => 'unauthorized_mobile_phone',
            'severity' => 'high',
            'incident_datetime' => now()->subMinutes(15),
            'description' => 'A phone was found under the desk during the examination.',
            'status' => ExamIncident::STATUS_SUBMITTED,
            'is_allegation_only' => true,
        ]);
    }

    /* ── supervision reports ─────────────────────────────────── */

    public function test_invigilator_submits_a_supervision_report_and_teacher_acknowledges_it(): void
    {
        $this->assign($this->creator, [$this->invigilator->id])->assertOk();

        $assignment = ExamInvigilator::firstOrFail();
        $assignment->update(['status' => ExamInvigilator::STATUS_ACCEPTED, 'accepted_at' => now()]);

        $response = $this->actingAs($this->invigilator, 'sanctum')
            ->postJson($this->url('/examinations/'.$this->exam->id.'/report'), [
                'conducted_successfully' => true,
                'had_interruptions' => false,
                'had_technical_problems' => false,
                'instructions_followed' => true,
                'suspicious_activities' => false,
                'misconduct_reported' => false,
                'general_observations' => 'The examination was calm.',
                'declaration_confirmed' => true,
            ]);

        $response->assertCreated();

        $report = ExamInvigilatorReport::firstOrFail();
        $this->assertSame(ExamInvigilatorReport::STATUS_SUBMITTED, $report->status);
        $this->assertTrue((bool) $report->declaration_confirmed);
        $this->assertNotNull($report->submitted_at);

        // A second submission is refused; the original stays as submitted.
        $this->actingAs($this->invigilator, 'sanctum')
            ->postJson($this->url('/examinations/'.$this->exam->id.'/report'), [
                'conducted_successfully' => false,
                'declaration_confirmed' => true,
            ])
            ->assertStatus(409);

        $this->actingAs($this->creator, 'sanctum')
            ->postJson($this->url('/teaching/reports/'.$report->id.'/acknowledge'), [])
            ->assertOk();

        $this->assertSame(ExamInvigilatorReport::STATUS_ACKNOWLEDGED, $report->fresh()->status);
        $this->assertNotNull($report->fresh()->acknowledged_at);
    }

    public function test_declaration_is_required_before_submitting_a_report(): void
    {
        $this->assign($this->creator, [$this->invigilator->id])->assertOk();
        ExamInvigilator::firstOrFail()->update(['status' => ExamInvigilator::STATUS_ACCEPTED]);

        $this->actingAs($this->invigilator, 'sanctum')
            ->postJson($this->url('/examinations/'.$this->exam->id.'/report'), [
                'conducted_successfully' => true,
            ])
            ->assertStatus(422);
    }

    public function test_another_teacher_cannot_acknowledge_a_report(): void
    {
        $this->assign($this->creator, [$this->invigilator->id])->assertOk();
        ExamInvigilator::firstOrFail()->update(['status' => ExamInvigilator::STATUS_ACCEPTED]);

        $report = ExamInvigilatorReport::create([
            'exam_id' => $this->exam->id,
            'invigilator_id' => $this->invigilator->id,
            'conducted_successfully' => true,
            'declaration_confirmed' => true,
            'status' => ExamInvigilatorReport::STATUS_SUBMITTED,
            'submitted_at' => now(),
        ]);

        $this->actingAs($this->outsider, 'sanctum')
            ->postJson($this->url('/teaching/reports/'.$report->id.'/acknowledge'), [])
            ->assertStatus(404);
    }

    public function test_teacher_requests_clarification_on_a_report(): void
    {
        $this->assign($this->creator, [$this->invigilator->id])->assertOk();

        $report = ExamInvigilatorReport::create([
            'exam_id' => $this->exam->id,
            'invigilator_id' => $this->invigilator->id,
            'conducted_successfully' => true,
            'declaration_confirmed' => true,
            'status' => ExamInvigilatorReport::STATUS_SUBMITTED,
            'submitted_at' => now(),
        ]);

        $this->actingAs($this->creator, 'sanctum')
            ->postJson($this->url('/teaching/reports/'.$report->id.'/clarification'), [
                'message' => 'Please explain the late arrival of three students.',
            ])
            ->assertOk();

        $this->assertSame(ExamInvigilatorReport::STATUS_CLARIFICATION, $report->fresh()->status);
        $this->assertSame('Please explain the late arrival of three students.', $report->fresh()->clarification_request);
    }

    /* ── administrator ───────────────────────────────────────── */

    public function test_administrator_records_a_disciplinary_decision(): void
    {
        $incident = $this->makeIncident();

        $this->actingAs($this->admin, 'sanctum')
            ->postJson($this->url('/admin/incidents/'.$incident->id.'/decision'), [
                'decision' => 'warning',
                'comments' => 'The evidence supports a written warning only.',
            ])
            ->assertOk();

        $incident->refresh();
        $this->assertSame('warning', $incident->decision);
        $this->assertNotNull($incident->decided_at);
        $this->assertSame(ExamIncident::STATUS_RESOLVED, $incident->status);
        $this->assertDatabaseHas('exam_incident_reviews', [
            'incident_id' => $incident->id,
            'review_type' => 'decision',
            'decision' => 'warning',
        ]);
    }

    public function test_teacher_cannot_reach_administrator_endpoints(): void
    {
        $this->actingAs($this->creator, 'sanctum')
            ->getJson($this->url('/admin/incidents'))
            ->assertStatus(403);
    }

    /* ── booking integrity ───────────────────────────────────── */

    public function test_removed_assignment_is_kept_for_history_and_not_hard_deleted(): void
    {
        $this->assign($this->creator, [$this->invigilator->id])->assertOk();

        $this->actingAs($this->creator, 'sanctum')
            ->deleteJson($this->url('/teaching/exams/'.$this->exam->id.'/invigilators/'.$this->invigilator->id))
            ->assertOk();

        $this->assertDatabaseHas('exam_invigilators', [
            'exam_id' => $this->exam->id,
            'teacher_id' => $this->invigilator->id,
            'status' => ExamInvigilator::STATUS_CANCELLED,
        ]);
    }

    public function test_summary_counts_pending_assignments(): void
    {
        $this->assign($this->creator, [$this->invigilator->id])->assertOk();

        $this->actingAs($this->invigilator, 'sanctum')
            ->getJson($this->url('/summary'))
            ->assertOk()
            ->assertJsonPath('data.pending', 1)
            ->assertJsonPath('data.total_assigned', 1);
    }
}
