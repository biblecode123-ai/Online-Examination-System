<?php

namespace Tests\Feature;

use App\Models\BlankAnswer;
use App\Models\Chapter;
use App\Models\Course;
use App\Models\Department;
use App\Models\Exam;
use App\Models\ExamCategory;
use App\Models\MatchingPair;
use App\Models\Question;
use App\Models\QuestionOption;
use App\Models\Role;
use App\Models\Topic;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * End-to-end Word (.docx) question import for a teacher real exam.
 *
 * Self-contained: each test gets a fresh SQLite in-memory database, and this
 * suite creates only the tables/columns the workflow reads or writes. It does
 * not depend on the legacy migration chain or a prepared MySQL database.
 *
 * It drives the public HTTP contract the frontend consumes:
 * upload/extract → review/edit/skip → import → verify created questions.
 */
class DocxImportWorkflowTest extends TestCase
{
    private const DOCX_MIME = 'application/vnd.openxmlformats-officedocument.wordprocessingml.document';

    protected function setUp(): void
    {
        parent::setUp();

        if (DB::connection()->getDriverName() === 'sqlite') {
            $this->createSchema();
            $this->seedTemplateTaxonomy();
        }

        Storage::fake('local');
    }

    /**
     * Minimal schema for this workflow. Columns mirror exactly what the
     * controllers, models and casts touch; there are no foreign keys because
     * the test never relies on cascade behaviour.
     */
    private function createSchema(): void
    {
        Schema::create('roles', function ($table) {
            $table->id();
            $table->string('name');
            $table->string('slug');
            $table->timestamps();
        });

        Schema::create('users', function ($table) {
            $table->id();
            $table->string('name');
            $table->string('email');
            $table->string('password');
            $table->unsignedBigInteger('role_id')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('exam_categories', function ($table) {
            $table->id();
            $table->string('name');
            $table->string('slug');
            $table->timestamps();
        });

        Schema::create('departments', function ($table) {
            $table->id();
            $table->string('name');
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('exams', function ($table) {
            $table->id();
            $table->string('exam_title');
            $table->text('description')->nullable();
            $table->unsignedBigInteger('category_id');
            $table->unsignedBigInteger('department_id')->nullable();
            $table->boolean('is_active')->default(true);
            $table->boolean('is_premium')->default(false);
            $table->string('audience')->default('public');
            $table->integer('total_time')->nullable();
            $table->integer('passing_percentage')->default(50);
            $table->unsignedBigInteger('created_by');
            $table->string('lifecycle_status', 16)->nullable();
            $table->string('exam_password_hash')->nullable();
            $table->string('password')->nullable();
            $table->text('real_exam_settings')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->dateTime('active_from')->nullable();
            $table->dateTime('active_until')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        // Read by the exam summary (decorate()).
        Schema::create('exam_students', function ($table) {
            $table->id();
            $table->unsignedBigInteger('exam_id');
            $table->boolean('is_active')->default(true);
        });

        Schema::create('exam_attempts', function ($table) {
            $table->id();
            $table->unsignedBigInteger('exam_id');
            $table->string('attempt_status')->nullable();
        });

        Schema::create('exam_questions', function ($table) {
            $table->unsignedBigInteger('exam_id');
            $table->unsignedBigInteger('question_id');
            $table->integer('order_number')->default(0);
            $table->integer('points')->default(1);
            $table->timestamps();
        });

        Schema::create('courses', function ($table) {
            $table->id();
            $table->string('code');
            $table->string('name');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        // The QuestionPublished notification listener joins topic → chapter.
        Schema::create('chapters', function ($table) {
            $table->id();
            $table->unsignedBigInteger('course_id')->nullable();
            $table->string('name');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('topics', function ($table) {
            $table->id();
            $table->unsignedBigInteger('chapter_id')->nullable();
            $table->string('topic_name');
            $table->text('description')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('questions', function ($table) {
            $table->id();
            $table->unsignedBigInteger('passage_id')->nullable();
            $table->unsignedBigInteger('topic_id')->nullable();
            $table->unsignedBigInteger('course_id')->nullable();
            $table->unsignedBigInteger('chapter_id')->nullable();
            $table->integer('order_number')->default(0);
            $table->text('question_text');
            $table->string('question_type', 50)->nullable();
            $table->string('difficulty')->nullable();
            $table->string('bloom_level')->nullable();
            $table->unsignedBigInteger('created_by');
            $table->boolean('approved')->default(false);
            $table->text('explanation')->nullable();
            $table->text('answer')->nullable();
            $table->integer('points')->default(1);
            $table->timestamps();
        });

        // Read eagerly by GET /v1/questions through QuestionResource.
        Schema::create('passages', function ($table) {
            $table->id();
            $table->string('title')->nullable();
            $table->text('content')->nullable();
            $table->timestamps();
        });

        Schema::create('question_groups', function ($table) {
            $table->id();
            $table->unsignedBigInteger('exam_id')->nullable();
            $table->string('title')->nullable();
            $table->text('description')->nullable();
            $table->timestamps();
        });

        Schema::create('instructions', function ($table) {
            $table->id();
            $table->string('context_type')->nullable();
            $table->unsignedBigInteger('context_id')->nullable();
            $table->text('content')->nullable();
            $table->string('type')->nullable();
            $table->integer('order_index')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        // QuestionOption has $timestamps = false and no SoftDeletes.
        Schema::create('question_options', function ($table) {
            $table->id();
            $table->unsignedBigInteger('question_id');
            $table->char('option_label', 1)->nullable();
            $table->text('option_text');
            $table->boolean('is_correct')->default(false);
        });

        Schema::create('matching_pairs', function ($table) {
            $table->id();
            $table->unsignedBigInteger('question_id');
            $table->text('left_item');
            $table->text('right_item');
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('blank_answers', function ($table) {
            $table->id();
            $table->unsignedBigInteger('question_id');
            $table->string('correct_answer');
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('exam_sections', function ($table) {
            $table->id();
            $table->unsignedBigInteger('exam_id');
            $table->string('heading_style');
            $table->string('numbering_style');
            $table->string('title');
            $table->integer('order')->default(0);
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('section_questions', function ($table) {
            $table->unsignedBigInteger('section_id');
            $table->unsignedBigInteger('question_id');
            $table->integer('order')->default(0);
            $table->timestamps();
        });

        Schema::create('docx_imports', function ($table) {
            $table->id();
            $table->unsignedBigInteger('exam_id');
            $table->unsignedBigInteger('uploaded_by')->nullable();
            $table->string('original_filename');
            $table->unsignedBigInteger('size')->default(0);
            $table->string('storage_path')->nullable();
            $table->string('status')->default('uploaded');
            $table->text('stats')->nullable();
            $table->text('warnings')->nullable();
            $table->text('settings')->nullable();
            $table->text('error')->nullable();
            $table->timestamp('extracted_at')->nullable();
            $table->timestamp('imported_at')->nullable();
            $table->timestamps();
        });

        Schema::create('docx_import_questions', function ($table) {
            $table->id();
            $table->unsignedBigInteger('docx_import_id');
            $table->unsignedInteger('position')->default(0);
            $table->string('question_type')->default('multiple_choice');
            $table->string('status')->default('draft');
            $table->unsignedBigInteger('question_id')->nullable();
            $table->text('problems')->nullable();
            $table->text('payload')->nullable();
            $table->text('error')->nullable();
            $table->timestamp('imported_at')->nullable();
            $table->timestamps();
        });
    }

    /**
     * The bundled template uses a Biology example; seed that hierarchy so the
     * template extract remains valid and its taxonomy resolves.
     */
    private function seedTemplateTaxonomy(): void
    {
        $now = now();
        $courseId = DB::table('courses')->insertGetId([
            'code' => 'BIO-101',
            'name' => 'Biology',
            'is_active' => true,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $hierarchy = [
            'Cell Biology' => ['ATP and Energy', 'Organelles', 'Cell Theory'],
            'Human Physiology' => ['Blood Composition', 'Cardiovascular System'],
            'Human Anatomy' => ['The Heart'],
        ];

        foreach ($hierarchy as $chapterName => $topicNames) {
            $chapterId = DB::table('chapters')->insertGetId([
                'course_id' => $courseId,
                'name' => $chapterName,
                'is_active' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            foreach ($topicNames as $topicName) {
                DB::table('topics')->insert([
                    'chapter_id' => $chapterId,
                    'topic_name' => $topicName,
                    'is_active' => true,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
        }
    }

    /* ── fixtures ────────────────────────────────────────────── */

    private function department(): Department
    {
        return Department::firstOrCreate(['name' => 'Docx Test Department']);
    }

    private function teacher(): User
    {
        $role = Role::firstOrCreate(['slug' => 'teacher'], ['name' => 'Teacher']);

        return User::create([
            'name' => 'Docx Teacher',
            'email' => uniqid('docx-teacher-', true) . '@example.test',
            'password' => 'secret',
            'role_id' => $role->id,
        ]);
    }

    private function createDraft(User $teacher): Exam
    {
        ExamCategory::firstOrCreate(['slug' => 'real-exam'], ['name' => 'Real Exam']);

        $res = $this->actingAs($teacher, 'sanctum')->postJson('/api/v1/teacher/real-exams', [
            'exam_title' => 'Docx Import Exam ' . uniqid(),
            'department_id' => $this->department()->id,
            'total_time' => 30,
            'passing_percentage' => 50,
            'exam_password' => 'exam-secret',
        ]);
        $res->assertCreated();

        return Exam::findOrFail($res->json('data.id'));
    }

    private function templateFile(): UploadedFile
    {
        $path = resource_path('templates/question_import_template.docx');
        $this->assertFileExists($path);

        return new UploadedFile($path, 'question-template.docx', self::DOCX_MIME, null, true);
    }

    private function shippedTemplateFile(): UploadedFile
    {
        $path = base_path('Question_Import_Template.docx');
        $this->assertFileExists($path);

        return new UploadedFile($path, 'Ofijan-Question-Import-Template.docx', self::DOCX_MIME, null, true);
    }

    private function upload(User $teacher, Exam $exam): array
    {
        return $this->uploadDocument($teacher, $exam, $this->templateFile());
    }

    private function uploadDocument(User $teacher, Exam $exam, UploadedFile $file, array $extra = []): array
    {
        $res = $this->actingAs($teacher, 'sanctum')->post(
            "/api/v1/teacher/real-exams/{$exam->id}/docx-imports",
            array_merge(['file' => $file, 'create_sections' => 1], $extra)
        );
        $res->assertCreated();

        return $res->json('data');
    }

    private function taxonomyDocument(string $course, string $chapter, string $topic): UploadedFile
    {
        return $this->docxFromLines([
            'Q: 1',
            'Type: multiple_choice',
            'Points: 2',
            'Course: ' . $course,
            'Chapter: ' . $chapter,
            'Topic: ' . $topic,
            'Question: What is a variable?',
            'A) A named value',
            'B) A loop',
            'Answer: A',
        ]);
    }

    private function blankAlternativesDocument(): UploadedFile
    {
        return $this->docxFromLines([
            'Q: 1',
            'Type: blank',
            'Points: 2',
            'Course: BIO-101',
            'Chapter: Cell Biology',
            'Topic: Cell Theory',
            'Question: The structural and functional unit of life is the ____.',
            'Answer: cell | cell membrane',
        ]);
    }

    private function docxFromLines(array $lines): UploadedFile
    {
        $phpWord = new \PhpOffice\PhpWord\PhpWord();
        $section = $phpWord->addSection();

        foreach ($lines as $line) {
            $section->addText($line);
        }

        $path = sys_get_temp_dir() . '/ofijan-taxonomy-' . uniqid('', true) . '.docx';
        \PhpOffice\PhpWord\IOFactory::createWriter($phpWord, 'Word2007')->save($path);
        $this->assertFileExists($path);

        return new UploadedFile($path, 'taxonomy.docx', self::DOCX_MIME, null, true);
    }

    private function storedQuestion(User $teacher, string $text): int
    {
        return (int) DB::table('questions')->insertGetId([
            'question_text' => $text,
            'question_type' => 'multiple_choice',
            'topic_id' => DB::table('topics')->value('id'),
            'created_by' => $teacher->id,
            'approved' => true,
            'points' => 1,
            'order_number' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    /* ── tests ───────────────────────────────────────────────── */

    /** @test */
    public function template_download_is_a_real_docx(): void
    {
        $teacher = $this->teacher();

        $res = $this->actingAs($teacher, 'sanctum')
            ->get('/api/v1/teacher/docx-imports/template');

        $res->assertOk();
        $this->assertStringContainsString('wordprocessingml', (string) $res->headers->get('content-type'));
        $this->assertGreaterThan(5000, strlen($res->streamedContent()));
    }

    /** @test */
    public function upload_extracts_every_question_type(): void
    {
        $teacher = $this->teacher();
        $exam = $this->createDraft($teacher);

        $row = $this->upload($teacher, $exam);

        $this->assertSame('extracted', $row['status']);
        $this->assertSame(6, $row['stats']['detected']);
        $this->assertSame(6, $row['stats']['valid']);
        $this->assertSame(0, $row['stats']['needs_review']);
        $this->assertCount(6, $row['questions']);

        $types = array_column(array_column($row['questions'], 'payload'), 'question_type');
        $this->assertSame(
            ['multiple_choice', 'multiple_choice', 'true_false', 'matching', 'blank', 'essay'],
            $types
        );

        // No question is written until the reviewer imports.
        $this->assertSame(0, Question::count());

        $mcq = $row['questions'][0]['payload'];
        $this->assertSame(2, $mcq['points']);
        $this->assertSame('B', $mcq['answer']);
        $this->assertTrue($mcq['options'][1]['is_correct']);

        $multi = $row['questions'][1]['payload'];
        $this->assertSame('A, B, C', $multi['answer']);

        $tf = $row['questions'][2]['payload'];
        $this->assertSame('True', $tf['answer']);

        $matching = $row['questions'][3]['payload']['matching'];
        $this->assertCount(3, $matching['column_a']);
        $this->assertCount(3, $matching['column_b']);
        $this->assertCount(3, $matching['pairs']);
        $this->assertSame([], $row['questions'][3]['problems']);

        $blank = $row['questions'][4]['payload'];
        $this->assertSame('cell', $blank['answer']);

        $essay = $row['questions'][5]['payload'];
        $this->assertStringContainsString('systemic pathway', $essay['question_text']);
    }

    /** @test */
    public function template_instruction_headings_are_not_appended_to_explanations(): void
    {
        $teacher = $this->teacher();
        $exam = $this->createDraft($teacher);
        $row = $this->uploadDocument($teacher, $exam, $this->shippedTemplateFile());

        $explanations = [
            'ATP serves as the primary and direct molecular energy currency for cellular work.',
            'Erythrocytes, leukocytes and thrombocytes are the formed elements of blood; chondrocytes are cartilage cells.',
            'The mammalian heart has four chambers: right atrium, left atrium, right ventricle, left ventricle.',
            'Mitochondria generate ATP, ribosomes synthesize proteins, chloroplasts perform photosynthesis.',
            'According to modern cell theory, the cell is the basic unit of all living organisms.',
            'Scoring Rubric (10 pts): (1) Left ventricle contraction and aortic ejection (2 pts); (2) Systemic capillary exchange (3 pts); (3) Venous collection into vena cava (3 pts); (4) Deoxygenated return to right atrium (2 pts).',
        ];

        $this->assertSame(
            $explanations,
            array_map(fn ($draft) => $draft['payload']['explanation'], $row['questions'])
        );

        foreach ($row['questions'] as $draft) {
            $explanation = (string) ($draft['payload']['explanation'] ?? '');
            foreach ([
                'Multiple Choice',
                'True / False',
                'Matching (Column A',
                'Fill in the Blank',
                'Essay / Short Answer',
                'Blank Template',
            ] as $heading) {
                $this->assertStringNotContainsString($heading, $explanation);
            }
        }

        $this->actingAs($teacher, 'sanctum')
            ->postJson("/api/v1/teacher/docx-imports/{$row['id']}/import", [
                'question_ids' => array_column($row['questions'], 'id'),
            ])
            ->assertOk()
            ->assertJsonPath('data.summary.imported', 6);

        $this->assertSame(
            $explanations,
            Question::orderBy('id')->get()->map(fn (Question $question) => $question->explanation)->all()
        );
    }

    /** @test */
    public function questions_endpoint_lists_only_questions_linked_to_the_requested_exam(): void
    {
        $teacher = $this->teacher();
        $exam = $this->createDraft($teacher);
        $otherExam = $this->createDraft($teacher);

        $linkedA = $this->storedQuestion($teacher, 'Linked to the requested exam A');
        $linkedB = $this->storedQuestion($teacher, 'Linked to the requested exam B');
        $other = $this->storedQuestion($teacher, 'Linked to another exam');
        $unattached = $this->storedQuestion($teacher, 'Not linked to any exam');

        foreach ([[$exam->id, $linkedA], [$exam->id, $linkedB], [$otherExam->id, $other]] as $index => [$examId, $questionId]) {
            DB::table('exam_questions')->insert([
                'exam_id' => $examId,
                'question_id' => $questionId,
                'order_number' => $index + 1,
                'points' => 1,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        $response = $this->actingAs($teacher, 'sanctum')
            ->getJson("/api/v1/questions?exam_id={$exam->id}&per_page=100");
        $response->assertOk();

        $ids = array_map(fn ($row) => (int) $row['id'], $response->json('data'));
        sort($ids);

        $this->assertSame([$linkedA, $linkedB], $ids);
        $this->assertNotContains($other, $ids);
        $this->assertNotContains($unattached, $ids);
    }

    /** @test */
    public function drafts_can_be_edited_and_skipped_before_import(): void
    {
        $teacher = $this->teacher();
        $exam = $this->createDraft($teacher);
        $row = $this->upload($teacher, $exam);
        $importId = $row['id'];
        $draftId = $row['questions'][0]['id'];

        $patch = $this->actingAs($teacher, 'sanctum')->patchJson(
            "/api/v1/teacher/docx-imports/{$importId}/questions/{$draftId}",
            [
                'points' => 4,
                'options' => [
                    ['label' => 'A', 'text' => 'One', 'is_correct' => false],
                    ['label' => 'B', 'text' => 'Two', 'is_correct' => true],
                    ['label' => 'C', 'text' => 'Three', 'is_correct' => false],
                    ['label' => 'D', 'text' => 'Four', 'is_correct' => false],
                ],
            ]
        );
        $patch->assertOk()
            ->assertJsonPath('data.payload.points', 4)
            ->assertJsonPath('data.can_import', true);

        $this->actingAs($teacher, 'sanctum')
            ->postJson("/api/v1/teacher/docx-imports/{$importId}/questions/{$draftId}/skip")
            ->assertOk()
            ->assertJsonPath('data.status', 'skipped');

        $this->actingAs($teacher, 'sanctum')
            ->postJson("/api/v1/teacher/docx-imports/{$importId}/questions/{$draftId}/restore")
            ->assertOk()
            ->assertJsonPath('data.status', 'draft');
    }

    /** @test */
    public function import_creates_questions_options_matching_and_exam_links(): void
    {
        $teacher = $this->teacher();
        $exam = $this->createDraft($teacher);
        $row = $this->upload($teacher, $exam);
        $importId = $row['id'];
        $ids = array_column($row['questions'], 'id');

        // Give the blank question a section so create_sections can be exercised.
        $blankDraftId = $row['questions'][4]['id'];
        $this->actingAs($teacher, 'sanctum')->patchJson(
            "/api/v1/teacher/docx-imports/{$importId}/questions/{$blankDraftId}",
            ['section' => ['title' => 'Cell Biology']]
        )->assertOk();

        $res = $this->actingAs($teacher, 'sanctum')->postJson(
            "/api/v1/teacher/docx-imports/{$importId}/import",
            ['question_ids' => $ids, 'create_sections' => true]
        );
        $res->assertOk();

        $this->assertSame(6, $res->json('data.summary.imported'));
        $this->assertSame(0, $res->json('data.summary.remaining'));
        $this->assertSame('imported', $res->json('data.import.status'));

        $this->assertSame(6, Question::count());
        $this->assertSame(6, (int) DB::table('exam_questions')->where('exam_id', $exam->id)->count());

        $multi = Question::where('question_type', 'multiple_choice')
            ->where('question_text', 'like', '%formed elements%')
            ->firstOrFail();
        $this->assertSame(3, QuestionOption::where('question_id', $multi->id)->where('is_correct', true)->count());

        $matching = Question::where('question_type', 'matching')->firstOrFail();
        $this->assertSame(3, MatchingPair::where('question_id', $matching->id)->count());

        $blank = Question::where('question_type', 'blank')->firstOrFail();
        $this->assertSame('cell', BlankAnswer::where('question_id', $blank->id)->value('correct_answer'));

        $this->assertTrue(
            DB::table('section_questions')->where('question_id', $blank->id)->exists(),
            'Expected the imported question to be linked to its section.'
        );

        $again = $this->actingAs($teacher, 'sanctum')->postJson(
            "/api/v1/teacher/docx-imports/{$importId}/import",
            ['question_ids' => $ids]
        );
        $again->assertOk();
        $this->assertSame(6, (int) $again->json('data.summary.skipped'));
        $this->assertSame(0, (int) $again->json('data.summary.imported'));
        $this->assertSame(6, Question::count());
    }

    /** @test */
    public function matching_distractors_are_flagged_and_block_the_import(): void
    {
        $teacher = $this->teacher();
        $exam = $this->createDraft($teacher);
        $row = $this->uploadDocument($teacher, $exam, $this->docxFromLines([
            'Q: 1',
            'Type: matching',
            'Points: 3',
            'Course: BIO-101',
            'Chapter: Cell Biology',
            'Topic: Organelles',
            'Question: Match each organelle with its function.',
            'Column A:',
            '1. Mitochondria',
            '2. Ribosomes',
            '3. Chloroplasts',
            'Column B:',
            'A. Energy production (ATP synthesis)',
            'B. Protein synthesis (translation)',
            'C. Photosynthesis (light energy conversion)',
            'D. Lipid metabolism',
            'E. DNA replication',
            'Matches:',
            '1 - A',
            '2 - B',
            '3 - C',
        ]));

        $matching = $row['questions'][0];
        $this->assertContains('matching_unused_options', array_column($matching['problems'], 'code'));
        $this->assertFalse($matching['can_import']);

        $this->actingAs($teacher, 'sanctum')
            ->postJson("/api/v1/teacher/docx-imports/{$row['id']}/import", [
                'question_ids' => [$matching['id']],
            ])
            ->assertOk()
            ->assertJsonPath('data.summary.imported', 0)
            ->assertJsonPath('data.summary.failed', 1);

        $this->assertSame(0, MatchingPair::count());
        $this->assertSame(0, Question::count());
    }

    /** @test */
    public function blank_answer_alternatives_are_flagged_and_block_the_import(): void
    {
        $teacher = $this->teacher();
        $exam = $this->createDraft($teacher);
        $row = $this->uploadDocument($teacher, $exam, $this->blankAlternativesDocument());

        $draft = $row['questions'][0];
        $this->assertSame(['cell', 'cell membrane'], $draft['payload']['blank_answers']);
        $this->assertSame('cell | cell membrane', $draft['payload']['answer']);
        $this->assertContains('multiple_blank_answers', array_column($draft['problems'], 'code'));
        $this->assertFalse($draft['can_import']);

        $this->actingAs($teacher, 'sanctum')
            ->postJson("/api/v1/teacher/docx-imports/{$row['id']}/import", [
                'question_ids' => [$draft['id']],
            ])
            ->assertOk()
            ->assertJsonPath('data.summary.imported', 0)
            ->assertJsonPath('data.summary.failed', 1);

        $this->assertSame(0, BlankAnswer::count());
        $this->assertSame(0, Question::count());
    }

    /** @test */
    public function editing_a_multi_answer_blank_to_one_value_clears_the_problem_and_imports(): void
    {
        $teacher = $this->teacher();
        $exam = $this->createDraft($teacher);
        $row = $this->uploadDocument($teacher, $exam, $this->blankAlternativesDocument());

        $draft = $row['questions'][0];
        $this->assertContains('multiple_blank_answers', array_column($draft['problems'], 'code'));

        $patched = $this->actingAs($teacher, 'sanctum')->patchJson(
            "/api/v1/teacher/docx-imports/{$row['id']}/questions/{$draft['id']}",
            ['answer' => 'cell']
        );
        $patched->assertOk()
            ->assertJsonPath('data.problems', [])
            ->assertJsonPath('data.can_import', true)
            ->assertJsonPath('data.payload.answer', 'cell')
            ->assertJsonPath('data.payload.blank_answers', ['cell']);

        $this->actingAs($teacher, 'sanctum')
            ->postJson("/api/v1/teacher/docx-imports/{$row['id']}/import", [
                'question_ids' => [$draft['id']],
            ])
            ->assertOk()
            ->assertJsonPath('data.summary.imported', 1)
            ->assertJsonPath('data.summary.failed', 0);

        $question = Question::where('question_type', 'blank')->firstOrFail();
        $this->assertSame('cell', BlankAnswer::where('question_id', $question->id)->value('correct_answer'));
    }

    /** @test */
    public function repeat_upload_requires_force_and_is_marked_as_a_repeat(): void
    {
        $teacher = $this->teacher();
        $exam = $this->createDraft($teacher);

        $first = $this->uploadDocument($teacher, $exam, $this->templateFile());
        $this->assertFalse($first['repeat_upload']);

        $rejected = $this->actingAs($teacher, 'sanctum')->post(
            "/api/v1/teacher/real-exams/{$exam->id}/docx-imports",
            ['file' => $this->templateFile(), 'create_sections' => 1]
        );
        $rejected->assertStatus(409)
            ->assertJsonPath('success', false)
            ->assertJsonPath('errors.code.0', 'duplicate_upload');
        $this->assertSame(1, DB::table('docx_imports')->count());

        $forced = $this->actingAs($teacher, 'sanctum')->post(
            "/api/v1/teacher/real-exams/{$exam->id}/docx-imports",
            ['file' => $this->templateFile(), 'force' => 1, 'create_sections' => 1]
        );
        $forced->assertCreated()
            ->assertJsonPath('data.repeat_upload', true);
        $this->assertSame(2, DB::table('docx_imports')->count());
    }

    /** @test */
    public function questions_already_in_the_exam_are_flagged_as_duplicates(): void
    {
        $teacher = $this->teacher();
        $exam = $this->createDraft($teacher);

        $first = $this->uploadDocument(
            $teacher,
            $exam,
            $this->taxonomyDocument('BIO-101', 'Cell Biology', 'Organelles')
        );
        $firstDraft = $first['questions'][0];
        $this->assertTrue($firstDraft['can_import']);

        $this->actingAs($teacher, 'sanctum')
            ->postJson("/api/v1/teacher/docx-imports/{$first['id']}/import", [
                'question_ids' => [$firstDraft['id']],
            ])
            ->assertOk()
            ->assertJsonPath('data.summary.imported', 1);
        $this->assertSame(1, Question::count());

        $repeat = $this->uploadDocument(
            $teacher,
            $exam,
            $this->taxonomyDocument('BIO-101', 'Cell Biology', 'Organelles'),
            ['force' => 1]
        );
        $draft = $repeat['questions'][0];
        $this->assertContains('duplicate_question', array_column($draft['problems'], 'code'));
        $this->assertFalse($draft['can_import']);
        $this->assertSame(1, $repeat['stats']['possible_duplicates']);

        // Saving an unrelated edit must not clear the duplicate flag.
        $patched = $this->actingAs($teacher, 'sanctum')->patchJson(
            "/api/v1/teacher/docx-imports/{$repeat['id']}/questions/{$draft['id']}",
            ['points' => 3]
        )->assertOk()->json('data');
        $this->assertContains('duplicate_question', array_column($patched['problems'], 'code'));

        $this->actingAs($teacher, 'sanctum')
            ->postJson("/api/v1/teacher/docx-imports/{$repeat['id']}/import", [
                'question_ids' => [$draft['id']],
            ])
            ->assertOk()
            ->assertJsonPath('data.summary.imported', 0)
            ->assertJsonPath('data.summary.failed', 1);

        $this->assertSame(1, Question::count());
    }

    /** @test */
    public function course_chapter_and_topic_resolve_to_real_taxonomy(): void
    {
        $teacher = $this->teacher();
        $exam = $this->createDraft($teacher);

        $course = Course::create([
            'code' => 'TAX-101',
            'name' => 'Taxonomy Course',
            'is_active' => true,
        ]);
        $chapter = Chapter::create([
            'course_id' => $course->id,
            'name' => 'Taxonomy Chapter',
            'is_active' => true,
        ]);
        $topic = Topic::create([
            'chapter_id' => $chapter->id,
            'topic_name' => 'Taxonomy Topic',
            'is_active' => true,
        ]);

        $row = $this->uploadDocument(
            $teacher,
            $exam,
            $this->taxonomyDocument($course->code, $chapter->name, $topic->topic_name)
        );

        $draft = $row['questions'][0];
        $this->assertSame([], $draft['problems']);
        $this->assertTrue($draft['can_import']);
        $this->assertSame('TAX-101', $draft['payload']['taxonomy']['course']);
        $this->assertSame($course->id, $draft['payload']['taxonomy']['course_id']);
        $this->assertSame($chapter->id, $draft['payload']['taxonomy']['chapter_id']);
        $this->assertSame($topic->id, $draft['payload']['taxonomy']['topic_id']);

        $this->actingAs($teacher, 'sanctum')
            ->postJson("/api/v1/teacher/docx-imports/{$row['id']}/import", [
                'question_ids' => [$draft['id']],
            ])
            ->assertOk()
            ->assertJsonPath('data.summary.imported', 1)
            ->assertJsonPath('data.summary.failed', 0);

        $question = Question::firstOrFail();
        $this->assertSame($course->id, $question->course_id);
        $this->assertSame($chapter->id, $question->chapter_id);
        $this->assertSame($topic->id, $question->topic_id);
    }

    /** @test */
    public function unresolved_taxonomy_values_are_flagged_and_block_the_import(): void
    {
        $teacher = $this->teacher();
        $exam = $this->createDraft($teacher);

        $row = $this->uploadDocument(
            $teacher,
            $exam,
            $this->taxonomyDocument('Missing Course', 'Missing Chapter', 'Missing Topic')
        );

        $draft = $row['questions'][0];
        $codes = array_column($draft['problems'], 'code');
        $this->assertContains('unresolved_course', $codes);
        $this->assertContains('unresolved_chapter', $codes);
        $this->assertContains('unresolved_topic', $codes);
        $this->assertFalse($draft['can_import']);

        $this->actingAs($teacher, 'sanctum')
            ->postJson("/api/v1/teacher/docx-imports/{$row['id']}/import", [
                'question_ids' => [$draft['id']],
            ])
            ->assertOk()
            ->assertJsonPath('data.summary.imported', 0)
            ->assertJsonPath('data.summary.failed', 1);

        $this->assertSame(0, Question::count());
    }

    /** @test */
    public function imports_are_scoped_to_the_owning_teacher(): void
    {
        $owner = $this->teacher();
        $other = $this->teacher();
        $exam = $this->createDraft($owner);
        $row = $this->upload($owner, $exam);

        $this->actingAs($other, 'sanctum')
            ->getJson("/api/v1/teacher/docx-imports/{$row['id']}")
            ->assertStatus(404);

        $this->actingAs($other, 'sanctum')
            ->getJson("/api/v1/teacher/real-exams/{$exam->id}/docx-imports")
            ->assertStatus(404);

        $this->actingAs($owner, 'sanctum')
            ->getJson("/api/v1/teacher/real-exams/{$exam->id}/docx-imports")
            ->assertOk()
            ->assertJsonCount(1, 'data.items');
    }
}
