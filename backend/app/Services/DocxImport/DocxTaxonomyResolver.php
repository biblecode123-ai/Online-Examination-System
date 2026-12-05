<?php

namespace App\Services\DocxImport;

use App\Models\Chapter;
use App\Models\Course;
use App\Models\Topic;

/**
 * Resolves the Course / Chapter / Topic labels found in a Word document to
 * existing curriculum records.
 *
 * Only existing records are matched; the importer never invents taxonomy, so
 * a typo or a missing row is reported to the reviewer instead of silently
 * falling back to a generic topic.
 */
class DocxTaxonomyResolver
{
    /**
     * @param  array{course?: mixed, chapter?: mixed, topic?: mixed}  $input
     * @return array{
     *     course: ?string,
     *     chapter: ?string,
     *     topic: ?string,
     *     course_id: ?int,
     *     chapter_id: ?int,
     *     topic_id: ?int,
     *     course_name: ?string,
     *     chapter_name: ?string,
     *     topic_name: ?string,
     *     problems: array<int, array{code: string, message: string}>
     * }
     */
    public function resolve(array $input): array
    {
        $raw = [
            'course' => $this->clean($input['course'] ?? null),
            'chapter' => $this->clean($input['chapter'] ?? null),
            'topic' => $this->clean($input['topic'] ?? null),
        ];

        $problems = [];
        $course = null;
        $chapter = null;
        $topic = null;

        if ($raw['course'] !== null) {
            $needle = mb_strtolower($raw['course']);
            $matches = Course::query()
                ->where(function ($query) use ($needle) {
                    $query->whereRaw('LOWER(code) = ?', [$needle])
                        ->orWhereRaw('LOWER(name) = ?', [$needle]);
                })
                ->orderBy('id')
                ->limit(2)
                ->get();

            if ($matches->isEmpty()) {
                $problems[] = $this->problem(
                    'unresolved_course',
                    sprintf('Course "%s" was not found in the curriculum.', $raw['course'])
                );
            } elseif ($matches->count() > 1) {
                $problems[] = $this->problem(
                    'ambiguous_course',
                    sprintf('Course "%s" matches more than one course. Use the unique course code.', $raw['course'])
                );
            } else {
                $course = $matches->first();
            }
        }

        if ($raw['chapter'] !== null) {
            $query = Chapter::query()
                ->whereRaw('LOWER(name) = ?', [mb_strtolower($raw['chapter'])]);
            if ($course) {
                $query->where('course_id', $course->id);
            }

            $matches = $query->orderBy('id')->limit(2)->get();

            if ($matches->isEmpty()) {
                $problems[] = $this->problem(
                    'unresolved_chapter',
                    sprintf(
                        'Chapter "%s" was not found%s.',
                        $raw['chapter'],
                        $course ? sprintf(' in course "%s"', $course->name) : ' in the curriculum'
                    )
                );
            } elseif ($matches->count() > 1) {
                $problems[] = $this->problem(
                    'ambiguous_chapter',
                    sprintf(
                        'Chapter "%s" matches more than one chapter%s.',
                        $raw['chapter'],
                        $course ? sprintf(' in course "%s"', $course->name) : ''
                    )
                );
            } else {
                $chapter = $matches->first();
            }
        }

        if ($raw['topic'] !== null) {
            $query = Topic::query()
                ->whereRaw('LOWER(topic_name) = ?', [mb_strtolower($raw['topic'])]);

            if ($chapter) {
                $query->where('chapter_id', $chapter->id);
            } elseif ($course) {
                $query->whereHas('chapter', fn ($chapterQuery) => $chapterQuery->where('course_id', $course->id));
            }

            $matches = $query->with('chapter')->orderBy('id')->limit(2)->get();

            if ($matches->isEmpty()) {
                $problems[] = $this->problem(
                    'unresolved_topic',
                    sprintf(
                        'Topic "%s" was not found%s.',
                        $raw['topic'],
                        $chapter ? sprintf(' in chapter "%s"', $chapter->name) : ' in the curriculum'
                    )
                );
            } elseif ($matches->count() > 1) {
                $problems[] = $this->problem(
                    'ambiguous_topic',
                    sprintf('Topic "%s" matches more than one topic; add its chapter to disambiguate.', $raw['topic'])
                );
            } else {
                $topic = $matches->first();
            }
        }

        // Fill in parents implied by a more specific, resolved value.
        if (! $chapter && $topic?->chapter_id) {
            $chapter = Chapter::find($topic->chapter_id);
        }
        if (! $course && $chapter?->course_id) {
            $course = Course::find($chapter->course_id);
        }

        if ($course && $chapter && (int) $chapter->course_id !== (int) $course->id) {
            $problems[] = $this->problem(
                'taxonomy_mismatch',
                sprintf('Chapter "%s" does not belong to course "%s".', $chapter->name, $course->name)
            );
        }
        if ($chapter && $topic && (int) $topic->chapter_id !== (int) $chapter->id) {
            $problems[] = $this->problem(
                'taxonomy_mismatch',
                sprintf('Topic "%s" does not belong to chapter "%s".', $topic->topic_name, $chapter->name)
            );
        }

        return [
            'course' => $raw['course'],
            'chapter' => $raw['chapter'],
            'topic' => $raw['topic'],
            'course_id' => $course?->id,
            'chapter_id' => $chapter?->id,
            'topic_id' => $topic?->id,
            'course_name' => $course?->name,
            'chapter_name' => $chapter?->name,
            'topic_name' => $topic?->topic_name,
            'problems' => $problems,
        ];
    }

    private function clean(mixed $value): ?string
    {
        if (! is_scalar($value)) {
            return null;
        }

        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }

    private function problem(string $code, string $message): array
    {
        return ['code' => $code, 'message' => $message];
    }
}
