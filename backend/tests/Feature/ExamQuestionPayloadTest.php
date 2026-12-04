<?php

namespace Tests\Feature;

use App\Models\ExamQuestion;
use App\Models\Exam;
use App\Models\Instruction;
use App\Models\Passage;
use App\Models\Question;
use App\Models\QuestionOption;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Universal instruction + passage payload (`GET /api/v1/exams/{id}/questions`,
 * ExamController::getWithQuestions — the endpoint every authed exam mode uses).
 *
 * Locks in:
 *   1. question-level instructions travel with each question;
 *   2. passage content + passage-scoped instructions travel with each
 *      passage-linked question (rendered ONCE client-side, deduped by id);
 *   3. instructions without passages still arrive (the universal principle —
 *      an instruction never requires a passage);
 *   4. inactive instructions are filtered;
 *   5. SECURITY: student payloads never gain is_correct/answer/explanation.
 *
 * Uses the bootstrap-fast pattern: RefreshDatabaseState::$migrated is set in
 * tests/bootstrap-fast.php, so the already-migrated test DB is reused and each
 * test is transaction-wrapped. Run with:
 *   DB_CONNECTION=mysql DB_DATABASE=ofijan_audit_test \
 *   php vendor/phpunit/phpunit --bootstrap tests/bootstrap-fast.php \
 *     --filter ExamQuestionPayloadTest
 */
class ExamQuestionPayloadTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware();
    }

    /* ── fixtures ───────────────────────────────────────────── */

    private function makeExamWithQuestion(string $label, array $questionAttrs = [], bool $withOptions = true): array
    {
        $creator = User::factory()->admin()->create();
        $student = User::factory()->create();

        $catId = (int) DB::table('exam_categories')->insertGetId([
            'name' => "Payload Cat {$label}", 'slug' => 'payload-cat-' . uniqid(),
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $examId = (int) DB::table('exams')->insertGetId([
            'exam_title' => "Payload Exam {$label} " . uniqid(),
            'category_id' => $catId,
            'total_time' => 60,
            'passing_percentage' => 50,
            'is_active' => 1,
            'audience' => 'public',
            'created_by' => $creator->id,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $questionId = (int) DB::table('questions')->insertGetId(array_merge([
            'question_text' => "Payload question {$label}?",
            'question_type' => 'multiple_choice',
            'points' => 1,
            'created_by' => $creator->id,
            'created_at' => now(), 'updated_at' => now(),
        ], $questionAttrs));

        if ($withOptions) {
            QuestionOption::create([
                'question_id' => $questionId,
                'option_label' => 'A',
                'option_text' => "Option A for {$label}",
                'is_correct' => true,
            ]);
            QuestionOption::create([
                'question_id' => $questionId,
                'option_label' => 'B',
                'option_text' => "Option B for {$label}",
                'is_correct' => false,
            ]);
        }

        ExamQuestion::create([
            'exam_id' => $examId,
            'question_id' => $questionId,
            'order_number' => 1,
            'points' => 2,
        ]);

        return [$student, $examId, $questionId];
    }

    /* ── tests ───────────────────────────────────────────────── */

    public function test_question_level_instruction_travels_with_payload(): void
    {
        [$student, $examId, $questionId] = $this->makeExamWithQuestion('instr');

        Instruction::create([
            'content' => 'Calculate the value using the formula provided below.',
            'type' => 'question',
            'context_type' => Question::class,
            'context_id' => $questionId,
            'order_index' => 0,
            'is_active' => true,
        ]);

        $res = $this->actingAs($student, 'sanctum')
            ->getJson("/api/v1/exams/{$examId}/questions")
            ->assertOk();

        $q = $res->json('questions.0');
        $this->assertNotNull($q);
        $this->assertSame(
            'Calculate the value using the formula provided below.',
            $q['instructions'][0]['content'] ?? null
        );
        $this->assertSame('question', $q['instructions'][0]['type'] ?? null);
    }

    public function test_passage_content_and_instructions_travel_with_linked_question(): void
    {
        [$student, $examId, $questionId] = $this->makeExamWithQuestion('passage');

        $passage = Passage::create([
            'title' => 'ABC Manufacturing Company',
            'content' => 'ABC Manufacturing Company has experienced declining productivity...',
        ]);
        DB::table('questions')->where('id', $questionId)->update(['passage_id' => $passage->id]);

        Instruction::create([
            'content' => 'Read the case carefully and answer the questions that follow.',
            'type' => 'passage',
            'context_type' => Passage::class,
            'context_id' => $passage->id,
            'order_index' => 0,
            'is_active' => true,
        ]);

        $res = $this->actingAs($student, 'sanctum')
            ->getJson("/api/v1/exams/{$examId}/questions")
            ->assertOk();

        $q = $res->json('questions.0');
        $this->assertSame('ABC Manufacturing Company', $q['passage']['title'] ?? null);
        $this->assertStringContainsString('declining productivity', $q['passage']['content'] ?? '');
        $this->assertSame(
            'Read the case carefully and answer the questions that follow.',
            $q['passage']['instructions'][0]['content'] ?? null
        );
    }

    public function test_instruction_without_passage_still_arrives(): void
    {
        [$student, $examId, $questionId] = $this->makeExamWithQuestion('nopassage');

        Instruction::create([
            'content' => 'For this question, choose the TWO statements that are correct.',
            'type' => 'question',
            'context_type' => Question::class,
            'context_id' => $questionId,
            'order_index' => 0,
            'is_active' => true,
        ]);

        $q = $this->actingAs($student, 'sanctum')
            ->getJson("/api/v1/exams/{$examId}/questions")
            ->assertOk()
            ->json('questions.0');

        $this->assertSame(
            'For this question, choose the TWO statements that are correct.',
            $q['instructions'][0]['content'] ?? null
        );
        $this->assertNull($q['passage']);
    }

    public function test_inactive_instructions_are_filtered(): void
    {
        [$student, $examId, $questionId] = $this->makeExamWithQuestion('inactive');

        Instruction::create([
            'content' => 'Active instruction.',
            'type' => 'question',
            'context_type' => Question::class,
            'context_id' => $questionId,
            'order_index' => 0,
            'is_active' => true,
        ]);
        Instruction::create([
            'content' => 'Retired draft instruction.',
            'type' => 'question',
            'context_type' => Question::class,
            'context_id' => $questionId,
            'order_index' => 1,
            'is_active' => false,
        ]);

        $instructions = $this->actingAs($student, 'sanctum')
            ->getJson("/api/v1/exams/{$examId}/questions")
            ->assertOk()
            ->json('questions.0.instructions');

        $this->assertCount(1, $instructions);
        $this->assertSame('Active instruction.', $instructions[0]['content']);
    }

    public function test_student_payload_never_exposes_answer_keys(): void
    {
        [$student, $examId, $questionId] = $this->makeExamWithQuestion('sec');

        $body = $this->actingAs($student, 'sanctum')
            ->getJson("/api/v1/exams/{$examId}/questions")
            ->assertOk()
            ->getContent();

        $this->assertStringNotContainsString('is_correct', $body);
        $this->assertStringNotContainsString('"answer"', $body);
    }
}
