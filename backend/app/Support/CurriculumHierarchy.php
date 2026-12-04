<?php

namespace App\Support;

use App\Models\Chapter;
use App\Models\Course;
use App\Models\Topic;

/**
 * Curriculum hierarchy integrity for Study Materials / Short Notes
 * (spec §9: the backend must reject invalid parent-child combinations —
 * frontend filtering alone is never sufficient).
 *
 * Uses the ACTUAL relationships discovered in the audit:
 *   - chapters.course_id  → courses.id
 *   - topics.chapter_id   → chapters.id
 *   - sub_topics.topic_id → topics.id
 *   - courses ↔ departments is many-to-many (course_department pivot),
 *     so department consistency is validated against that pivot.
 */
class CurriculumHierarchy
{
    /**
     * Validate that a set of curriculum ids forms one unbroken chain.
     *
     * @return array{ok: bool, field?: string, message?: string}
     */
    public static function validate(
        $chapterId,
        $topicId,
        $subTopicId,
        $courseId,
        $departmentId = null
    ): array {
        $chapterId = $chapterId !== null ? (int) $chapterId : null;
        $topicId = $topicId !== null ? (int) $topicId : null;
        $subTopicId = $subTopicId !== null ? (int) $subTopicId : null;
        $courseId = $courseId !== null ? (int) $courseId : null;
        $departmentId = $departmentId !== null ? (int) $departmentId : null;

        if ($topicId !== null) {
            $topic = Topic::find($topicId);
            if ($topic && $topic->chapter_id !== $chapterId) {
                return ['ok' => false, 'field' => 'topic_id', 'message' => 'The selected topic does not belong to the selected chapter.'];
            }
        }

        if ($subTopicId !== null) {
            $subTopic = \App\Models\SubTopic::find($subTopicId);
            if ($subTopic) {
                if ((int) $subTopic->topic_id !== (int) $topicId) {
                    return ['ok' => false, 'field' => 'sub_topic_id', 'message' => 'The selected sub-topic does not belong to the selected topic.'];
                }
            }
        }

        if ($chapterId !== null) {
            $chapter = Chapter::find($chapterId);
            if ($chapter && $chapter->course_id !== $courseId) {
                return ['ok' => false, 'field' => 'chapter_id', 'message' => 'The selected chapter does not belong to the selected course.'];
            }
        }

        if ($departmentId !== null && $courseId !== null) {
            $inDepartment = Course::whereKey($courseId)
                ->whereHas('departments', fn ($q) => $q->where('departments.id', $departmentId))
                ->exists();
            if (! $inDepartment) {
                return ['ok' => false, 'field' => 'course_id', 'message' => 'The selected course does not belong to the selected department.'];
            }
        }

        return ['ok' => true];
    }
}
