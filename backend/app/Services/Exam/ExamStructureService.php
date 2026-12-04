<?php

namespace App\Services\Exam;

use App\Models\Exam;
use App\Models\ExamSection;
use App\Models\Instruction;
use App\Models\Question;
use App\Models\User;
use App\Support\ExamLifecycle;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Exam structure: general instructions, Parts/Sections (with their own
 * instructions and optional shared material) and the question associations.
 *
 * The exam's question order stays authoritative in `exam_questions`
 * (order_number) — the structure service rewrites it from the section
 * order, so the student clients, the access service and the teacher
 * preview always agree on one single order.
 */
final class ExamStructureService
{
    public const HEADING_STYLES = ['part', 'section', 'custom'];

    public const NUMBERING_STYLES = ['roman', 'arabic', 'none'];

    public const SHARED_MATERIAL_TYPES = ['none', 'scenario', 'passage', 'table', 'diagram', 'other'];

    /** Maximum number of Parts/Sections in one exam. */
    public const MAX_SECTIONS = 50;

    /**
     * Whether the structure of an exam may still be changed.
     *
     * A teacher-governed exam is frozen once it was started or completed,
     * and any exam that already has attempts keeps the exact structure the
     * students saw.
     */
    public static function isEditable(Exam $exam): bool
    {
        if (ExamLifecycle::isGoverned($exam)
            && in_array($exam->lifecycle_status, [ExamLifecycle::STARTED, ExamLifecycle::COMPLETED], true)) {
            return false;
        }

        if ($exam->examAttempts()->exists()) {
            return false;
        }

        return true;
    }

    /**
     * Human readable reason why the structure is locked (null = editable).
     */
    public static function lockReason(Exam $exam): ?string
    {
        if (ExamLifecycle::isGoverned($exam)
            && in_array($exam->lifecycle_status, [ExamLifecycle::STARTED, ExamLifecycle::COMPLETED], true)) {
            return 'This exam has already been started; its content and structure are locked.';
        }

        if ($exam->examAttempts()->exists()) {
            return 'This exam already has examination attempts; its content and structure are locked.';
        }

        return null;
    }

    /**
     * The general exam instructions (rich text) as stored.
     */
    public static function generalInstructions(Exam $exam): ?string
    {
        $instruction = $exam->instructions()
            ->where('type', 'exam')
            ->where('is_active', true)
            ->orderBy('order_index')
            ->first();

        return $instruction?->content;
    }

    /**
     * Store the general exam instructions. An empty value removes them.
     */
    public static function setGeneralInstructions(Exam $exam, ?string $html): void
    {
        $clean = ExamContentSanitizer::clean($html);

        $existing = $exam->instructions()
            ->where('type', 'exam')
            ->orderBy('order_index')
            ->first();

        if ($clean === '') {
            $existing?->delete();

            return;
        }

        if ($existing) {
            $existing->update([
                'content' => $clean,
                'is_active' => true,
            ]);

            return;
        }

        $exam->instructions()->create([
            'content' => $clean,
            'type' => 'exam',
            'order_index' => 0,
            'is_active' => true,
        ]);
    }

    /**
     * Build the full structure payload of an exam.
     *
     * @param  bool  $includeQuestionDetails  Include the question text/type in
     *                                          the payload (teacher preview).
     */
    public static function structure(Exam $exam, bool $includeQuestionDetails = true): array
    {
        $sections = $exam->sections()
            ->with('questions')
            ->get()
            ->sortBy('order')
            ->values();

        $poolIds = self::poolQuestionIds($exam);

        $sectionRows = [];
        $sectionedIds = [];

        foreach ($sections as $index => $section) {
            $questionIds = $section->questions
                ->pluck('id')
                ->map(fn ($id) => (int) $id)
                ->values()
                ->all();

            $sectionedIds = array_merge($sectionedIds, $questionIds);

            $sectionRows[] = [
                'id' => (int) $section->id,
                'heading_style' => $section->heading_style,
                'numbering_style' => $section->numbering_style,
                'title' => $section->title,
                'heading' => self::heading(
                    $section->heading_style,
                    $section->numbering_style,
                    (string) $section->title,
                    $index + 1
                ),
                'instructions' => $section->instructions,
                'shared_material_type' => $section->shared_material_type,
                'shared_material_content' => $section->shared_material_content,
                'media_references' => $section->media_references,
                'order' => (int) $section->order,
                'question_ids' => $questionIds,
            ];
        }

        $independentIds = array_values(array_diff($poolIds, $sectionedIds));

        // Authoritative numbering: sections first (in order), then the
        // independent questions.
        $numbers = [];
        $position = 1;
        foreach ($sectionRows as $row) {
            foreach ($row['question_ids'] as $questionId) {
                $numbers[$questionId] = $position++;
            }
        }
        foreach ($independentIds as $questionId) {
            $numbers[$questionId] = $position++;
        }

        $questionDetails = [];
        if ($includeQuestionDetails) {
            $questionDetails = self::questionDetails($exam, array_keys($numbers));
        }

        foreach ($sectionRows as $index => $row) {
            $sectionRows[$index]['questions'] = array_map(
                fn (int $questionId) => $questionDetails[$questionId] ?? [
                    'id' => $questionId,
                    'number' => $numbers[$questionId] ?? null,
                ],
                $row['question_ids']
            );
        }

        $independentQuestions = array_map(
            fn (int $questionId) => $questionDetails[$questionId] ?? [
                'id' => $questionId,
                'number' => $numbers[$questionId] ?? null,
            ],
            $independentIds
        );

        return [
            'exam_id' => (int) $exam->id,
            'instructions' => self::generalInstructions($exam),
            'editable' => self::isEditable($exam),
            'lock_reason' => self::lockReason($exam),
            'sections' => $sectionRows,
            'independent_question_ids' => $independentIds,
            'independent_questions' => $independentQuestions,
            'questions' => array_values($questionDetails),
        ];
    }

    /**
     * Persist the structure of an exam in a single transaction.
     *
     * @param  array  $payload  instructions, sections[], independent_question_ids[]
     * @return array             the saved structure
     */
    public static function save(Exam $exam, array $payload, User $actor): array
    {
        return DB::transaction(function () use ($exam, $payload, $actor) {
            $sectionsInput = $payload['sections'] ?? [];

            if (count($sectionsInput) > self::MAX_SECTIONS) {
                throw ValidationException::withMessages([
                    'sections' => 'An exam can hold at most ' . self::MAX_SECTIONS . ' parts or sections.',
                ]);
            }

            $existingSectionIds = $exam->sections()
                ->pluck('id')
                ->map(fn ($id) => (int) $id)
                ->all();

            $keptSectionIds = [];
            $assignments = [];

            foreach (array_values($sectionsInput) as $index => $input) {
                $row = [
                    'exam_id' => (int) $exam->id,
                    'heading_style' => $input['heading_style'],
                    'numbering_style' => $input['numbering_style'],
                    'title' => trim((string) $input['title']),
                    'instructions' => self::nullableContent($input['instructions'] ?? null),
                    'shared_material_type' => $input['shared_material_type'],
                    'shared_material_content' => self::nullableContent($input['shared_material_content'] ?? null),
                    'media_references' => $input['media_references'] ?? null,
                    'order' => $index,
                ];

                $sectionId = isset($input['id']) ? (int) $input['id'] : null;

                if ($sectionId !== null && in_array($sectionId, $existingSectionIds, true)) {
                    ExamSection::where('id', $sectionId)->update($row);
                } else {
                    $sectionId = (int) ExamSection::create($row)->id;
                }

                $keptSectionIds[] = $sectionId;
                $assignments[$sectionId] = array_values(array_map(
                    'intval',
                    $input['question_ids'] ?? []
                ));
            }

            // Sections that are gone keep their questions: the questions stay
            // in the exam and become independent questions further down.
            ExamSection::where('exam_id', $exam->id)
                ->whereNotIn('id', $keptSectionIds ?: [0])
                ->get()
                ->each(fn (ExamSection $section) => $section->delete());

            $referencedIds = [];
            foreach ($assignments as $questionIds) {
                foreach ($questionIds as $questionId) {
                    if (isset($referencedIds[$questionId])) {
                        throw ValidationException::withMessages([
                            'sections' => 'A question can only appear once in an exam. Question #' . $questionId . ' is used more than once.',
                        ]);
                    }

                    $referencedIds[$questionId] = true;
                }
            }

            $independentInput = array_values(array_map(
                'intval',
                $payload['independent_question_ids'] ?? []
            ));

            foreach ($independentInput as $questionId) {
                if (isset($referencedIds[$questionId])) {
                    throw ValidationException::withMessages([
                        'independent_question_ids' => 'Question #' . $questionId . ' is already part of a part or section.',
                    ]);
                }
            }

            $allIds = array_values(array_unique(array_merge(array_keys($referencedIds), $independentInput)));
            self::assertQuestionsUsable($exam, $allIds);

            // Attach questions that are new to this exam.
            $poolIds = self::poolQuestionIds($exam);
            $nextOrder = (int) (DB::table('exam_questions')->where('exam_id', $exam->id)->max('order_number') ?? 0);

            foreach ($allIds as $questionId) {
                if (in_array($questionId, $poolIds, true)) {
                    continue;
                }

                $question = Question::find($questionId);

                $exam->questions()->attach($questionId, [
                    'order_number' => ++$nextOrder,
                    'points' => $question?->points ?? 1,
                ]);
            }

            // Sync the question membership of every section.
            foreach ($assignments as $sectionId => $questionIds) {
                DB::table('section_questions')->where('section_id', $sectionId)->delete();

                foreach ($questionIds as $position => $questionId) {
                    DB::table('section_questions')->insert([
                        'section_id' => $sectionId,
                        'question_id' => $questionId,
                        'order' => $position,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                }
            }

            // Questions of the exam that no section claims are kept as
            // independent questions — they are never deleted silently.
            $poolIds = self::poolQuestionIds($exam);
            $remaining = array_values(array_diff($poolIds, array_keys($referencedIds)));
            $preserved = [];

            $independent = [];
            foreach ($independentInput as $questionId) {
                if (! in_array($questionId, $independent, true)) {
                    $independent[] = $questionId;
                }
            }

            foreach ($remaining as $questionId) {
                if (! in_array($questionId, $independent, true)) {
                    $preserved[] = $questionId;
                    $independent[] = $questionId;
                }
            }

            // Rewrite the authoritative exam question order: sections first,
            // then the independent questions.
            $ordered = [];
            foreach ($assignments as $questionIds) {
                foreach ($questionIds as $questionId) {
                    $ordered[] = $questionId;
                }
            }
            foreach ($independent as $questionId) {
                $ordered[] = $questionId;
            }

            $order = 1;
            foreach ($ordered as $questionId) {
                DB::table('exam_questions')
                    ->where('exam_id', $exam->id)
                    ->where('question_id', $questionId)
                    ->update(['order_number' => $order]);

                $order++;
            }

            if (array_key_exists('instructions', $payload)) {
                self::setGeneralInstructions($exam, $payload['instructions'] ?? null);
            }

            $structure = self::structure($exam->fresh(['sections.questions', 'instructions']));

            if ($preserved !== []) {
                $structure['preserved_question_ids'] = $preserved;
            }

            return $structure;
        });
    }

    /**
     * Reject question ids that do not exist or that already belong to the
     * structure of a different exam.
     *
     * @param  array<int, int>  $questionIds
     */
    private static function assertQuestionsUsable(Exam $exam, array $questionIds): void
    {
        if ($questionIds === []) {
            return;
        }

        $known = Question::whereIn('id', $questionIds)->pluck('id')->map(fn ($id) => (int) $id)->all();

        $missing = array_values(array_diff($questionIds, $known));
        if ($missing !== []) {
            throw ValidationException::withMessages([
                'questions' => 'Unknown question(s): #' . implode(', #', $missing) . '.',
            ]);
        }

        $foreign = DB::table('section_questions as sq')
            ->join('exam_sections as es', 'sq.section_id', '=', 'es.id')
            ->whereIn('sq.question_id', $questionIds)
            ->where('es.exam_id', '!=', $exam->id)
            ->whereNull('es.deleted_at')
            ->pluck('sq.question_id')
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values()
            ->all();

        if ($foreign !== []) {
            throw ValidationException::withMessages([
                'questions' => 'Question(s) #' . implode(', #', $foreign) . ' already belong to another exam.',
            ]);
        }
    }

    /**
     * The question ids of an exam, in the authoritative order.
     *
     * @return array<int, int>
     */
    public static function poolQuestionIds(Exam $exam): array
    {
        return DB::table('exam_questions')
            ->where('exam_id', $exam->id)
            ->orderBy('order_number')
            ->orderBy('id')
            ->pluck('question_id')
            ->map(fn ($id) => (int) $id)
            ->values()
            ->all();
    }

    /**
     * Lightweight question details for the teacher preview.
     *
     * @param  array<int, int>  $questionIds
     * @return array<int, array>
     */
    private static function questionDetails(Exam $exam, array $questionIds): array
    {
        if ($questionIds === []) {
            return [];
        }

        $questions = Question::with('topic')
            ->whereIn('id', $questionIds)
            ->get()
            ->keyBy('id');

        $points = DB::table('exam_questions')
            ->where('exam_id', $exam->id)
            ->whereIn('question_id', $questionIds)
            ->pluck('points', 'question_id');

        $details = [];
        foreach ($questionIds as $questionId) {
            $question = $questions->get($questionId);

            if (! $question) {
                continue;
            }

            $details[$questionId] = [
                'id' => (int) $question->id,
                'question_text' => $question->question_text,
                'question_type' => $question->question_type,
                'points' => (int) ($points[$questionId] ?? $question->points ?? 1),
                'topic' => $question->topic ? [
                    'id' => (int) $question->topic->id,
                    'topic_name' => $question->topic->topic_name,
                ] : null,
            ];
        }

        return $details;
    }

    /**
     * The displayed heading of a part/section.
     *
     * The number is the position of the item inside the exam, rendered with
     * the chosen numbering style. Titles that already carry their own
     * number ("Part I: …", "3. …") are never numbered twice.
     */
    public static function heading(string $style, string $numbering, string $title, int $position): string
    {
        $title = trim($title);
        $prefix = match ($style) {
            'part' => 'Part',
            'section' => 'Section',
            default => '',
        };

        if ($numbering === 'none') {
            return $title;
        }

        $number = $numbering === 'roman'
            ? self::roman($position)
            : (string) $position;

        // A title that already starts with a label or a number keeps its own
        // wording — the automatic number is not added a second time.
        if (self::titleCarriesOwnNumber($title)) {
            return $title;
        }

        if ($prefix === '') {
            return $title === '' ? $number : $number . ': ' . $title;
        }

        return $title === '' ? $prefix . ' ' . $number : $prefix . ' ' . $number . ': ' . $title;
    }

    /**
     * Whether the teacher already typed a number or label into the title.
     */
    private static function titleCarriesOwnNumber(string $title): bool
    {
        if ($title === '') {
            return false;
        }

        return (bool) preg_match(
            '/^\s*(?:part|section)\b\s*[0-9ivxlcdm]*\s*[:.\-–—]?/i',
            $title
        ) || (bool) preg_match('/^\s*(?:[0-9]+|[ivxlcdm]+)\s*[.):\-–—]/i', $title);
    }

    /**
     * Roman numeral for a positive integer.
     */
    public static function roman(int $number): string
    {
        if ($number < 1) {
            return (string) $number;
        }

        $map = [
            'M' => 1000, 'CM' => 900, 'D' => 500, 'CD' => 400,
            'C' => 100, 'XC' => 90, 'L' => 50, 'XL' => 40,
            'X' => 10, 'IX' => 9, 'V' => 5, 'IV' => 4, 'I' => 1,
        ];

        $result = '';

        foreach ($map as $symbol => $value) {
            while ($number >= $value) {
                $result .= $symbol;
                $number -= $value;
            }
        }

        return $result;
    }

    /**
     * Sanitize a rich-text field, returning null when it is empty.
     */
    private static function nullableContent(?string $html): ?string
    {
        $clean = ExamContentSanitizer::clean($html);

        return $clean === '' ? null : $clean;
    }
}
