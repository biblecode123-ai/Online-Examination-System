<?php

namespace App\Services\Exam;

use App\Models\ExamAttempt;
use App\Models\StudyMaterial;
use App\Services\ShortNoteProtectionService;
use Illuminate\Support\Facades\Auth;

class ExamAttemptShortNoteRecommendationService
{
    public function getRecommendations(int $examAttemptId): array
    {
        $attempt = ExamAttempt::with(['studentAnswers.question'])->findOrFail($examAttemptId);
        
        // Authorization check: student can only access their own attempt
        if ($attempt->user_id !== Auth::id()) {
            abort(403, 'Unauthorized access.');
        }

        $incorrectQuestions = $attempt->studentAnswers
            ->filter(fn ($answer) => !$answer->is_correct)
            ->map(fn ($answer) => $answer->question);

        if ($incorrectQuestions->isEmpty()) {
            return [];
        }

        $recommendations = [];

        foreach ($incorrectQuestions as $question) {
            $note = $this->findMatchingNote($question);

            // authorize() returns null when access is granted (EntitlementService
            // + audience + published checks); [status, message] otherwise.
            if ($note && ShortNoteProtectionService::authorize(Auth::user(), $note) === null) {
                $noteId = $note->id;
                if (!isset($recommendations[$noteId])) {
                    $recommendations[$noteId] = [
                        'note' => $note,
                        'related_incorrect_questions' => 0
                    ];
                }
                $recommendations[$noteId]['related_incorrect_questions']++;
            }
        }

        return array_values(array_map(function ($item) {
            $note = $item['note'];
            return [
                'id' => $note->id,
                'title' => $note->title,
                'description' => $note->description,
                'course' => ['id' => $note->course_id, 'name' => $note->course->name ?? ''],
                'chapter' => ['id' => $note->chapter_id, 'name' => $note->chapter->name ?? ''],
                'topic' => ['id' => $note->topic_id, 'name' => $note->topic->topic_name ?? ''],
                'subtopic' => ['id' => $note->sub_topic_id, 'name' => $note->subTopic->sub_topic_name ?? ''],
                'related_incorrect_question_count' => $item['related_incorrect_questions'],
                'access' => ['allowed' => true] // Access is already verified by ShortNoteProtectionService
            ];
        }, $recommendations));
    }

    private function findMatchingNote($question): ?StudyMaterial
    {
        $query = StudyMaterial::query()
            ->where('type', 'short_note')
            ->where('status', 'published');

        // Priority 1: Subtopic
        if ($question->sub_topic_id) {
            $note = (clone $query)->where('sub_topic_id', $question->sub_topic_id)->first();
            if ($note) return $note;
        }

        // Priority 2: Topic
        if ($question->topic_id) {
            $note = (clone $query)->where('topic_id', $question->topic_id)->first();
            if ($note) return $note;
        }

        // Priority 3: Chapter
        if ($question->chapter_id) {
            $note = (clone $query)->where('chapter_id', $question->chapter_id)->first();
            if ($note) return $note;
        }

        // Priority 4: Course
        if ($question->course_id) {
            $note = (clone $query)->where('course_id', $question->course_id)->first();
            if ($note) return $note;
        }

        return null;
    }
}
