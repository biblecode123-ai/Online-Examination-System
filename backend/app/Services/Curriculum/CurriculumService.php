<?php

namespace App\Services\Curriculum;

use App\Models\Curriculum;
use App\Models\Course;
use App\Models\Chapter;
use App\Models\Topic;
use App\Models\Question;
use App\Models\StudyMaterial;
use Illuminate\Support\Collection;

class CurriculumService
{
    public function getCurriculumTree(int $departmentId): array
    {
        $curricula = Curriculum::where('department_id', $departmentId)
            ->with(['courses.chapters.topics' => function ($q) {
                $q->withCount('questions');
            }])
            ->get();

        return $curricula->toArray();
    }

    public function createCurriculum(array $data): Curriculum
    {
        return Curriculum::create($data);
    }

    public function updateCurriculum(int $id, array $data): Curriculum
    {
        $curriculum = Curriculum::findOrFail($id);
        $curriculum->update($data);
        return $curriculum;
    }

    public function deleteCurriculum(int $id): void
    {
        Curriculum::findOrFail($id)->delete();
    }

    public function createCourse(array $data): Course
    {
        $departmentIds = $data['department_ids'] ?? [];
        unset($data['department_ids']);

        $course = Course::create($data);

        if (!empty($departmentIds)) {
            $course->departments()->attach($departmentIds);
        }

        return $course;
    }

    public function updateCourse(int $id, array $data): Course
    {
        $departmentIds = $data['department_ids'] ?? null;
        unset($data['department_ids']);

        $course = Course::findOrFail($id);
        $course->update($data);

        if ($departmentIds !== null) {
            $course->departments()->sync($departmentIds);
        }

        return $course;
    }

    public function deleteCourse(int $id): void
    {
        Course::findOrFail($id)->delete();
    }

    public function createChapter(array $data): Chapter
    {
        return Chapter::create($data);
    }

    public function updateChapter(int $id, array $data): Chapter
    {
        $chapter = Chapter::findOrFail($id);
        $chapter->update($data);
        return $chapter;
    }

    public function deleteChapter(int $id): void
    {
        Chapter::findOrFail($id)->delete();
    }

    public function getCoursesByDepartment(int $departmentId): Collection
    {
        return Course::whereHas('departments', fn($q) => $q->where('departments.id', $departmentId))
            ->with('chapters')
            ->get();
    }

    public function getChaptersByCourse(int $courseId): Collection
    {
        return Chapter::where('course_id', $courseId)
            ->with(['topics' => function ($q) {
                $q->withCount('questions');
            }])
            ->orderBy('order_index')
            ->get();
    }

    public function getTopicsByChapter(int $chapterId): Collection
    {
        return Topic::where('chapter_id', $chapterId)
            ->withCount('questions')
            ->orderBy('topic_name')
            ->get();
    }

    public function getCourseAnalytics(int $courseId): array
    {
        $course = Course::withCount(['chapters', 'topics', 'questions'])->findOrFail($courseId);

        return [
            'course' => $course,
            'chapter_count' => $course->chapters_count,
            'topic_count' => $course->topics_count,
            'question_count' => $course->questions_count,
            'study_material_count' => StudyMaterial::where('course_id', $courseId)->count(),
        ];
    }
}
