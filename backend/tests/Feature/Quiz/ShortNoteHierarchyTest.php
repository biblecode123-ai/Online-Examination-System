<?php

namespace Tests\Feature\Quiz;

use App\Models\Course;
use App\Models\Department;
use App\Models\Chapter;
use App\Models\Topic;
use App\Models\SubTopic;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;

/**
 * Short Note / Study Material curriculum hierarchy integrity (spec §9/§20/§21):
 * the backend must reject parent-child mismatches (a topic from another
 * chapter, a course from another department, etc.) even though every id
 * exists individually.
 */
class ShortNoteHierarchyTest extends QuizTestCase
{
    private int $adminId;

    private Department $departmentA;

    private Department $departmentB;

    private Course $courseA1;

    private Course $courseB1;

    private Chapter $chapterA1;

    private Topic $topicA1;

    private SubTopic $subTopicA1;

    protected function setUp(): void
    {
        parent::setUp();

        $admin = \App\Models\User::factory()->admin()->create();
        $this->adminId = $admin->id;
        Sanctum::actingAs($admin, ['*']);

        $college = \App\Models\College::create(['name' => 'Test College']);

        $this->departmentA = Department::create(['name' => 'Veterinary Medicine', 'college_id' => $college->id]);
        $this->departmentB = Department::create(['name' => 'Nursing', 'college_id' => $college->id]);

        $this->courseA1 = Course::create(['code' => 'ANAT', 'name' => 'Anatomy']);
        $this->courseA1->departments()->attach($this->departmentA->id);

        $this->courseB1 = Course::create(['code' => 'FUND', 'name' => 'Fundamentals']);
        $this->courseB1->departments()->attach($this->departmentB->id);

        $this->chapterA1 = Chapter::create(['name' => 'Digestive System', 'course_id' => $this->courseA1->id]);
        $this->topicA1 = Topic::create(['topic_name' => 'Stomach', 'chapter_id' => $this->chapterA1->id]);
        $this->subTopicA1 = SubTopic::create(['name' => 'Gastric Glands', 'topic_id' => $this->topicA1->id]);
    }

    private function storePayload(array $overrides = []): array
    {
        return array_merge([
            'title' => 'Gastric Glands',
            'type' => 'short_note',
            'level' => 'sub_topic',
            'department_id' => $this->departmentA->id,
            'course_id' => $this->courseA1->id,
            'chapter_id' => $this->chapterA1->id,
            'topic_id' => $this->topicA1->id,
            'sub_topic_id' => $this->subTopicA1->id,
            'material_url' => 'https://example.com/note.pdf',
            'material_type' => 'pdf',
        ], $overrides);
    }

    public function test_valid_hierarchy_is_accepted(): void
    {
        $this->postJson('/api/v1/study-materials', $this->storePayload())
            ->assertStatus(201);

        $this->assertDatabaseHas('study_materials', [
            'title' => 'Gastric Glands',
            'type' => 'short_note',
            'sub_topic_id' => $this->subTopicA1->id,
        ]);
    }

    public function test_topic_from_another_chapter_is_rejected(): void
    {
        $otherChapter = Chapter::create(['name' => 'Cardiovascular', 'course_id' => $this->courseA1->id]);
        $otherTopic = Topic::create(['topic_name' => 'Heart', 'chapter_id' => $otherChapter->id]);

        $this->postJson('/api/v1/study-materials', $this->storePayload([
            'topic_id' => $otherTopic->id,
        ]))->assertStatus(422)
            ->assertJsonValidationErrors(['topic_id']);
    }

    public function test_subtopic_from_another_topic_is_rejected(): void
    {
        $otherTopic = Topic::create(['topic_name' => 'Esophagus', 'chapter_id' => $this->chapterA1->id]);
        $orphanSub = SubTopic::create(['name' => 'Mucosa', 'topic_id' => $otherTopic->id]);

        $this->postJson('/api/v1/study-materials', $this->storePayload([
            'topic_id' => $this->topicA1->id,
            'sub_topic_id' => $orphanSub->id,
        ]))->assertStatus(422)
            ->assertJsonValidationErrors(['sub_topic_id']);
    }

    public function test_chapter_from_another_course_is_rejected(): void
    {
        $foreignChapter = Chapter::create(['name' => 'Foreign Chapter', 'course_id' => $this->courseB1->id]);

        $this->postJson('/api/v1/study-materials', $this->storePayload([
            'chapter_id' => $foreignChapter->id,
            // isolate the chapter violation from the (then-invalid) topic chain
            'topic_id' => null,
            'sub_topic_id' => null,
        ]))->assertStatus(422)
            ->assertJsonValidationErrors(['chapter_id']);
    }

    public function test_course_from_another_department_is_rejected(): void
    {
        $this->postJson('/api/v1/study-materials', $this->storePayload([
            'department_id' => $this->departmentB->id,
            'course_id' => $this->courseA1->id,
        ]))->assertStatus(422)
            ->assertJsonValidationErrors(['course_id']);
    }

    public function test_course_level_note_does_not_require_subtopic(): void
    {
        $this->postJson('/api/v1/study-materials', $this->storePayload([
            'level' => 'course',
            'chapter_id' => null,
            'topic_id' => null,
            'sub_topic_id' => null,
        ]))->assertStatus(201);

        $this->assertDatabaseHas('study_materials', ['title' => 'Gastric Glands', 'level' => 'course']);
    }

    public function test_uploaded_file_material_is_accepted(): void
    {
        Storage::fake('public');

        $this->postJson('/api/v1/study-materials', $this->storePayload([
            'material_url' => null,
            'file' => UploadedFile::fake()->create('note.pdf', 100, 'application/pdf'),
        ]))->assertStatus(201);

        $row = \App\Models\StudyMaterial::where('title', 'Gastric Glands')->first();
        $this->assertNotNull($row);
        $this->assertNotSame('', $row->file_path);
    }

    public function test_department_relation_is_loaded_on_index(): void
    {
        $this->postJson('/api/v1/study-materials', $this->storePayload())->assertStatus(201);

        $rows = $this->getJson('/api/v1/study-materials?type=short_note')
            ->assertOk()
            ->json('data');

        $this->assertNotEmpty($rows);
        $first = $rows[0];
        $this->assertSame($this->departmentA->name, $first['department']['name'] ?? null);
        $this->assertSame('Anatomy', $first['course']['name'] ?? null);
    }
}
