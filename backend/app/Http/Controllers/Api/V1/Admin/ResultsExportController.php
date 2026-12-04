<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Models\AcademicLevel;
use App\Models\AcademicSection;
use App\Models\Exam;
use App\Models\ExamAttempt;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ResultsExportController extends Controller
{
    /**
     * Attempt policy used for the per-student summary (format=summary).
     *
     * One row per student per examination. The row reports the student's
     * highest-scoring COMPLETED attempt; ties are broken by the most recent
     * submission. A student who has no completed attempt is reported from
     * their most recent attempt and marked "Incomplete". The "Attempts"
     * column counts every attempt in the filtered set.
     */
    private const ATTEMPT_POLICY = 'Best completed attempt per student per examination (highest obtained marks, ties to the latest submission); students without a completed attempt are shown from their latest attempt and marked Incomplete.';

    /**
     * Question points per examination, used only to report the real maximum
     * marks of the examination. Scores, pass marks and pass/fail decisions are
     * read from the stored attempt fields written during result processing.
     *
     * @var array<int, array<int, float>>
     */
    private array $examQuestionPoints = [];

    public function export(Request $request, $exam = null)
    {
        if ($exam !== null) {
            $request->merge(['exam_id' => $exam]);
        }
        $filters = $request->validate([
            'exam_id' => 'nullable|integer|exists:exams,id',
            'department_id' => 'nullable|integer|exists:departments,id',
            'academic_level_id' => 'nullable|integer|exists:academic_levels,id',
            'academic_section_id' => 'nullable|integer|exists:academic_sections,id',
            'academic_year' => 'nullable|string|max:255',
            'status' => 'nullable|string|max:50',
            'date_from' => 'nullable|date',
            'date_to' => 'nullable|date',
            'user_id' => 'nullable|integer|exists:users,id',
            'category_id' => 'nullable|integer|exists:exam_categories,id',
            'format' => 'nullable|in:detailed,summary',
        ]);

        $format = $filters['format'] ?? 'detailed';

        $actor = $request->user();
        $isTeacher = $actor->hasRole('teacher');
        $isAdmin = $actor->hasRole('admin');

        if (! $isTeacher && ! $isAdmin) {
            abort(403, 'You are not authorized to export examination results.');
        }

        // Teachers may only export examinations they own, and must name one.
        if ($isTeacher) {
            if (empty($filters['exam_id'])) {
                abort(403, 'Teachers must select an examination they own.');
            }
            $ownsExam = Exam::where('id', $filters['exam_id'])
                ->where('created_by', $actor->id)
                ->exists();
            if (! $ownsExam) {
                abort(403, 'You may only export examinations you created.');
            }
            $filters['_teacher_exam_ids'] = Exam::where('created_by', $actor->id)->pluck('id')->all();
        }

        // Department-scoped admins (those assigned a department) may only export
        // within that department. A null department_id means a global admin.
        if ($isAdmin && ! empty($actor->department_id)) {
            $scopeDeptId = (int) $actor->department_id;

            if (! empty($filters['department_id']) && (int) $filters['department_id'] !== $scopeDeptId) {
                abort(403, 'You may only export results for your own department.');
            }
            $filters['department_id'] = $scopeDeptId;

            if (! empty($filters['academic_level_id'])) {
                $levelInScope = AcademicLevel::where('id', $filters['academic_level_id'])
                    ->where('department_id', $scopeDeptId)
                    ->exists();
                if (! $levelInScope) {
                    abort(403, 'The selected academic level is outside your department.');
                }
            }

            if (! empty($filters['academic_section_id'])) {
                $sectionInScope = AcademicSection::where('id', $filters['academic_section_id'])
                    ->whereHas('academicLevel', function ($q) use ($scopeDeptId) {
                        $q->where('department_id', $scopeDeptId);
                    })->exists();
                if (! $sectionInScope) {
                    abort(403, 'The selected section is outside your department.');
                }
            }
        }

        $query = ExamAttempt::query()
            ->with(['user.activeEnrollment.academicLevel', 'user.activeEnrollment.section', 'user.department', 'exam.category', 'exam.department']);

        if (! empty($filters['_teacher_exam_ids'])) {
            $query->whereIn('exam_id', $filters['_teacher_exam_ids']);
        }

        if (!empty($filters['exam_id'])) {
            $query->where('exam_id', $filters['exam_id']);
        }
        if (!empty($filters['department_id'])) {
            $query->whereHas('exam', function ($q) use ($filters) {
                $q->where('department_id', $filters['department_id']);
            });
        }
        if (!empty($filters['category_id'])) {
            $query->whereHas('exam', function ($q) use ($filters) {
                $q->where('category_id', $filters['category_id']);
            });
        }
        if (!empty($filters['user_id'])) {
            $query->where('user_id', $filters['user_id']);
        }
        if (!empty($filters['status'])) {
            $query->where('status', $filters['status']);
        }
        if (!empty($filters['date_from'])) {
            $query->whereDate('created_at', '>=', $filters['date_from']);
        }
        if (!empty($filters['date_to'])) {
            $query->whereDate('created_at', '<=', $filters['date_to']);
        }

        // Academic organization filters via student enrollments
        if (!empty($filters['academic_level_id']) || !empty($filters['academic_section_id']) || !empty($filters['academic_year'])) {
            $query->whereHas('user', function ($uq) use ($filters) {
                $uq->whereHas('enrollments', function ($eq) use ($filters) {
                    if (!empty($filters['academic_level_id'])) {
                        $eq->where('academic_level_id', $filters['academic_level_id']);
                    }
                    if (!empty($filters['academic_section_id'])) {
                        $eq->where('academic_section_id', $filters['academic_section_id']);
                    }
                    if (!empty($filters['academic_year'])) {
                        $eq->where('academic_year', $filters['academic_year']);
                    }
                    $eq->where('enrollment_status', 'active');
                });
            });
        }

        $attempts = $query->orderBy('created_at', 'desc')->orderBy('id', 'desc')->get();

        // One group per student per examination, with its reported attempt.
        $groups = $this->groupAttemptsByStudent($attempts);
        $reported = array_map(fn ($group) => $group['attempt'], $groups);

        $spreadsheet = new Spreadsheet();

        if ($format === 'summary') {
            $sheet = $spreadsheet->getActiveSheet();
            $sheet->setTitle('Student Summary');
            $this->writeStudentSummarySheet($sheet, $groups);
        } else {
            $sheet = $spreadsheet->getActiveSheet();
            $sheet->setTitle('Examination Results');
            $this->writeDetailedSheet($sheet, $attempts);
        }

        // Summary sheet: always computed from the deduplicated per-student rows
        // so a student with several attempts is never counted twice.
        $summarySheet = $spreadsheet->createSheet();
        $summarySheet->setTitle('Summary');
        $this->writeSummarySheet($summarySheet, $reported, $attempts);

        $this->writeSectionPerformanceSheet($spreadsheet, $reported);

        // Examination Information
        $infoSheet = $spreadsheet->createSheet();
        $infoSheet->setTitle('Examination Information');
        $examModel = null;
        if (!empty($filters['exam_id'])) {
            $examModel = Exam::with('category')->find($filters['exam_id']);
        }
        $appliedFilters = array_filter(
            array_diff_key($filters, ['_teacher_exam_ids' => true]),
            fn ($value) => $value !== null && $value !== ''
        );
        $appliedFilters['format'] = $format;

        $infoRows = [
            ['Field', 'Value'],
            ['Examination Title', $examModel ? $examModel->exam_title : 'All examinations'],
            ['Examination Category', $examModel && $examModel->category ? $examModel->category->name : 'All'],
            ['Total Marks', $examModel ? $this->sumQuestionPoints((int) $examModel->id) : ''],
            ['Passing Percentage', $examModel ? ($examModel->passing_percentage ?? '') : ''],
            ['Export Format', $format === 'summary' ? 'Per-student summary' : 'Detailed attempts'],
            ['Attempt Policy', self::ATTEMPT_POLICY],
            ['Marks & Result Source', 'Total Marks is the examination maximum (sum of question points, limited to a capped attempt\'s questions). Score (%), Pass Mark (%) and Result are read from the stored attempt fields written by result processing, so partial marks are preserved and nothing is recalculated.'],
            ['Rows Exported', $format === 'summary' ? count($groups) : $attempts->count()],
            ['Attempts Matched', $attempts->count()],
            ['Export Date', now()->format('Y-m-d H:i:s')],
            ['Applied Filters', $this->safe(json_encode($appliedFilters))],
        ];
        $r = 1;
        foreach ($infoRows as $ir) {
            $infoSheet->fromArray($ir, null, 'A' . $r, true);
            $r++;
        }
        $infoSheet->getStyle('A1:B1')->getFont()->setBold(true);
        $infoSheet->getColumnDimension('A')->setWidth(24);
        $infoSheet->getColumnDimension('B')->setWidth(90);

        $writer = new Xlsx($spreadsheet);
        $filename = 'examination_results_' . $format . '_' . now()->format('Ymd_His') . '.xlsx';

        $response = new StreamedResponse(function () use ($writer) {
            $writer->save('php://output');
        });
        $response->headers->set('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        $response->headers->set('Content-Disposition', 'attachment; filename="' . $filename . '"');
        $response->headers->set('Cache-Control', 'max-age=0');

        return $response;
    }

    /**
     * Group attempts per student per examination and pick the reported attempt.
     *
     * @return array<string, array{attempt: ExamAttempt, attempts: Collection}>
     */
    private function groupAttemptsByStudent(Collection $attempts): array
    {
        $groups = [];

        foreach ($attempts as $attempt) {
            // Anonymous/session-only attempts must not be merged with each other.
            $studentKey = $attempt->user_id
                ? 'u' . $attempt->user_id
                : 's' . ($attempt->session_id ?? $attempt->id);
            $key = ($attempt->exam_id ?? 0) . ':' . $studentKey;

            if (! isset($groups[$key])) {
                $groups[$key] = ['attempt' => $attempt, 'attempts' => collect()];
            }

            $groups[$key]['attempts']->push($attempt);

            if ($this->isBetterAttempt($attempt, $groups[$key]['attempt'])) {
                $groups[$key]['attempt'] = $attempt;
            }
        }

        return $groups;
    }

    /**
     * Best-attempt comparison: a completed attempt beats any incomplete one,
     * then the higher obtained marks wins, then the later submission.
     */
    private function isBetterAttempt(ExamAttempt $candidate, ExamAttempt $current): bool
    {
        $candidateCompleted = $candidate->status === 'completed';
        $currentCompleted = $current->status === 'completed';

        if ($candidateCompleted !== $currentCompleted) {
            return $candidateCompleted;
        }

        $candidateScore = (float) ($candidate->score ?? 0);
        $currentScore = (float) ($current->score ?? 0);

        if ($candidateScore != $currentScore) {
            return $candidateScore > $currentScore;
        }

        return $this->attemptTimestamp($candidate) > $this->attemptTimestamp($current);
    }

    private function attemptTimestamp(ExamAttempt $attempt)
    {
        return $attempt->completed_at
            ?? $attempt->end_time
            ?? $attempt->created_at
            ?? now();
    }

    /**
     * @param  array<string, array{attempt: ExamAttempt, attempts: Collection}>  $groups
     */
    private function writeStudentSummarySheet($sheet, array $groups): void
    {
        $headers = [
            'No.', 'Student ID', 'Student Name', 'Department', 'Academic Level',
            'Academic Year', 'Section', 'Examination Title', 'Category', 'Attempts',
            'Attempt Date', 'Total Questions', 'Correct Answers', 'Incorrect Answers',
            'Unanswered', 'Total Marks', 'Score (%)', 'Pass Mark (%)', 'Result',
            'Attempt Status', 'Time Taken (s)',
        ];

        $this->writeHeader($sheet, $headers);

        // Rank within each examination: highest percentage first, then name.
        uasort($groups, function ($a, $b) {
            $examA = $a['attempt']->exam->exam_title ?? '';
            $examB = $b['attempt']->exam->exam_title ?? '';
            if ($examA !== $examB) {
                return strcmp($examA, $examB);
            }

            $scoreA = (float) ($a['attempt']->score ?? 0);
            $scoreB = (float) ($b['attempt']->score ?? 0);
            if ($scoreA !== $scoreB) {
                return $scoreB <=> $scoreA;
            }

            return strcmp($a['attempt']->user->name ?? '', $b['attempt']->user->name ?? '');
        });

        $row = 2;
        $no = 1;
        foreach ($groups as $group) {
            $attempt = $group['attempt'];
            $context = $this->attemptContext($attempt);
            $exam = $context['exam'];
            $totalQuestions = $attempt->total_questions ?? 0;

            $values = [
                $no++, $context['user']->id ?? '', $this->safe($context['user']->name ?? ''),
                $this->safe($context['department']), $this->safe($context['level']),
                $this->safe($context['academic_year']), $this->safe($context['section']),
                $this->safe($exam->exam_title ?? ''),
                $this->safe($exam && $exam->category ? $exam->category->name : ''),
                $group['attempts']->count(),
                $this->attemptTimestamp($attempt)->format('Y-m-d H:i:s'),
                $totalQuestions,
                $attempt->correct_answers ?? 0,
                $attempt->wrong_answers ?? 0,
                $attempt->skipped_answers ?? 0,
                $this->maximumMarks($attempt),
                (float) ($attempt->score ?? 0),
                $attempt->getEffectivePassMark(),
                $this->safe($this->resultStatus($attempt)),
                $this->safe($attempt->status),
                $attempt->time_taken ?? 0,
            ];

            $sheet->fromArray($values, null, 'A' . $row, true);
            $row++;
        }

        $lastRow = max($row - 1, 2);
        $sheet->setAutoFilter('A1:U' . $lastRow);
    }

    private function writeDetailedSheet($sheet, Collection $attempts): void
    {
        $headers = [
            'No.', 'Student ID', 'Student Name', 'Department', 'Academic Level',
            'Academic Year', 'Section', 'Examination Title', 'Category',
            'Examination Date', 'Total Questions', 'Correct Answers', 'Incorrect Answers',
            'Unanswered', 'Total Marks', 'Score (%)', 'Pass Mark (%)', 'Result',
            'Attempt Status', 'Time Taken (s)', 'Submission Date',
        ];

        $this->writeHeader($sheet, $headers);

        $row = 2;
        $no = 1;
        foreach ($attempts as $attempt) {
            $context = $this->attemptContext($attempt);
            $user = $context['user'];
            $exam = $context['exam'];
            $totalQuestions = $attempt->total_questions ?? 0;
            $correct = $attempt->correct_answers ?? 0;

            $values = [
                $no++, $user->id ?? '', $this->safe($user->name ?? ''), $this->safe($context['department']), $this->safe($context['level']),
                $this->safe($context['academic_year']), $this->safe($context['section']), $this->safe($exam->exam_title ?? ''), $this->safe($exam && $exam->category ? $exam->category->name : ''),
                $exam && $exam->created_at ? $exam->created_at->format('Y-m-d') : '',
                $totalQuestions, $correct, $attempt->wrong_answers ?? 0, $attempt->skipped_answers ?? 0,
                $this->maximumMarks($attempt), (float) ($attempt->score ?? 0), $attempt->getEffectivePassMark(),
                $this->safe($this->resultStatus($attempt)), $this->safe($attempt->status), $attempt->time_taken ?? 0,
                $attempt->end_time ? $attempt->end_time->format('Y-m-d H:i:s') : ($attempt->completed_at ? $attempt->completed_at->format('Y-m-d H:i:s') : ''),
            ];
            $sheet->fromArray($values, null, 'A' . $row, true);
            $row++;
        }
        $lastRow = max($row - 1, 2);
        $sheet->setAutoFilter('A1:U' . $lastRow);
    }

    /**
     * Overall metrics plus a per-examination breakdown, computed once per
     * student per examination from the reported attempts.
     *
     * @param  ExamAttempt[]  $reported
     */
    private function writeSummarySheet($sheet, array $reported, Collection $attempts): void
    {
        $completed = array_values(array_filter($reported, fn ($a) => $a->status === 'completed'));
        $passed = array_values(array_filter($completed, fn ($a) => $a->getEffectivePassed()));
        $failed = array_values(array_filter($completed, fn ($a) => ! $a->getEffectivePassed()));
        $scores = array_map(fn ($a) => (float) ($a->score ?? 0), $completed);
        $studentIds = array_filter(array_map(fn ($a) => $a->user_id, $reported));
        $examCounts = $attempts->groupBy('exam_id')->map->count();

        $summaryRows = [
            ['Metric', 'Value'],
            ['Total Students', count(array_unique($studentIds))],
            ['Students Reported', count($reported)],
            ['Total Attempts', $attempts->count()],
            ['Students With Completed Attempt', count($completed)],
            ['Students With Multiple Attempts', count(array_filter($reported, fn ($a) => $examCounts[$a->exam_id] > 1))],
            ['Passed', count($passed)],
            ['Failed', count($failed)],
            ['Pass Percentage', count($completed) > 0 ? round((count($passed) / count($completed)) * 100, 2) . '%' : '0%'],
            ['Average Score (%)', count($scores) > 0 ? round(array_sum($scores) / count($scores), 2) : 0],
            ['Highest Score (%)', count($scores) > 0 ? max($scores) : 0],
            ['Lowest Score (%)', count($scores) > 0 ? min($scores) : 0],
            ['Attempt Policy', self::ATTEMPT_POLICY],
        ];

        $r = 1;
        foreach ($summaryRows as $sr) {
            $sheet->fromArray($sr, null, 'A' . $r, true);
            $r++;
        }
        $sheet->getStyle('A1:B1')->getFont()->setBold(true);
        $sheet->getStyle('A1:B1')->getFill()
            ->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('594FB6');
        $sheet->getStyle('A1:B1')->getFont()->getColor()->setRGB('FFFFFF');

        // Per-examination breakdown
        $perExam = [];
        foreach ($reported as $attempt) {
            $examId = $attempt->exam_id;
            if (! isset($perExam[$examId])) {
                $perExam[$examId] = [
                    'title' => $attempt->exam->exam_title ?? ('Exam #' . $examId),
                    'students' => 0,
                    'attempts' => $examCounts[$examId] ?? 0,
                    'completed' => 0,
                    'passed' => 0,
                    'failed' => 0,
                    'scores' => [],
                ];
            }
            $perExam[$examId]['students']++;
            if ($attempt->status === 'completed') {
                $perExam[$examId]['completed']++;
                $perExam[$examId]['scores'][] = (float) ($attempt->score ?? 0);
                $attempt->getEffectivePassed()
                    ? $perExam[$examId]['passed']++
                    : $perExam[$examId]['failed']++;
            }
        }

        $r += 2;
        $sheet->fromArray(['Per-Examination Breakdown'], null, 'A' . $r, true);
        $sheet->getStyle('A' . $r)->getFont()->setBold(true);
        $r++;
        $sheet->fromArray([
            'Examination', 'Students', 'Attempts', 'Completed', 'Passed', 'Failed',
            'Average Score (%)', 'Highest Score (%)', 'Lowest Score (%)', 'Pass Rate',
        ], null, 'A' . $r, true);
        $sheet->getStyle('A' . $r . ':J' . $r)->getFont()->setBold(true);
        $r++;

        uasort($perExam, fn ($a, $b) => strcmp($a['title'], $b['title']));
        foreach ($perExam as $pe) {
            $count = count($pe['scores']);
            $sheet->fromArray([
                $this->safe($pe['title']),
                $pe['students'],
                $pe['attempts'],
                $pe['completed'],
                $pe['passed'],
                $pe['failed'],
                $count > 0 ? round(array_sum($pe['scores']) / $count, 2) : 0,
                $count > 0 ? max($pe['scores']) : 0,
                $count > 0 ? min($pe['scores']) : 0,
                ($pe['passed'] + $pe['failed']) > 0 ? round(($pe['passed'] / ($pe['passed'] + $pe['failed'])) * 100, 2) . '%' : '0%',
            ], null, 'A' . $r, true);
            $r++;
        }

        foreach (['A' => 60, 'B' => 22, 'C' => 14, 'D' => 12, 'E' => 12, 'F' => 12, 'G' => 14, 'H' => 14, 'I' => 14, 'J' => 12] as $col => $width) {
            $sheet->getColumnDimension($col)->setWidth($width);
        }
    }

    /**
     * Section performance, counted once per student per examination.
     *
     * @param  ExamAttempt[]  $reported
     */
    private function writeSectionPerformanceSheet(Spreadsheet $spreadsheet, array $reported): void
    {
        $sectionData = [];
        foreach ($reported as $attempt) {
            $context = $this->attemptContext($attempt);
            $enrollment = $context['enrollment'];
            if (!$enrollment || !$enrollment->academic_section_id) {
                continue;
            }
            $key = $enrollment->academic_section_id;
            if (!isset($sectionData[$key])) {
                $sectionData[$key] = [
                    'department' => $context['department'],
                    'level' => $context['level'],
                    'section' => $context['section'],
                    'scores' => [],
                    'pass' => 0,
                    'fail' => 0,
                    'count' => 0,
                ];
            }
            $sectionData[$key]['count']++;
            if ($attempt->status === 'completed') {
                $sectionData[$key]['scores'][] = (float) ($attempt->score ?? 0);
                $attempt->getEffectivePassed()
                    ? $sectionData[$key]['pass']++
                    : $sectionData[$key]['fail']++;
            }
        }

        if (empty($sectionData)) {
            return;
        }

        $secSheet = $spreadsheet->createSheet();
        $secSheet->setTitle('Section Performance');
        $this->writeHeader($secSheet, ['Department', 'Academic Level', 'Section', 'Student Count', 'Average Score (%)', 'Pass Count', 'Fail Count', 'Pass Rate']);
        $r = 2;
        foreach ($sectionData as $sd) {
            $avg = count($sd['scores']) > 0 ? round(array_sum($sd['scores']) / count($sd['scores']), 2) : 0;
            $passRate = ($sd['pass'] + $sd['fail']) > 0 ? round(($sd['pass'] / ($sd['pass'] + $sd['fail'])) * 100, 2) . '%' : '0%';
            $secSheet->fromArray([
                $this->safe($sd['department']), $this->safe($sd['level']), $this->safe($sd['section']),
                $sd['count'], $avg, $sd['pass'], $sd['fail'], $passRate,
            ], null, 'A' . $r, true);
            $r++;
        }
    }

    /**
     * @return array{user: ?User, exam: ?Exam, enrollment: mixed, level: string, section: string, academic_year: string, department: string}
     */
    private function attemptContext(ExamAttempt $attempt): array
    {
        $user = $attempt->user;
        $exam = $attempt->exam;
        $enrollment = $user ? $user->activeEnrollment : null;

        return [
            'user' => $user,
            'exam' => $exam,
            'enrollment' => $enrollment,
            'level' => $enrollment && $enrollment->academicLevel ? $enrollment->academicLevel->name : '',
            'section' => $enrollment && $enrollment->section ? $enrollment->section->name : '',
            'academic_year' => $enrollment ? ($enrollment->academic_year ?? '') : '',
            'department' => $exam && $exam->department
                ? $exam->department->name
                : ($user && $user->department ? $user->department->name : ''),
        ];
    }

    /**
     * The examination's real maximum marks (sum of the question points that
     * result processing used as its denominator). Capped attempts only cover
     * the subset of questions they were served.
     */
    private function maximumMarks(ExamAttempt $attempt): float
    {
        return $this->sumQuestionPoints((int) $attempt->exam_id, $attempt->access_question_ids);
    }

    private function sumQuestionPoints(int $examId, ?array $allowedIds = null): float
    {
        if (! array_key_exists($examId, $this->examQuestionPoints)) {
            $this->examQuestionPoints[$examId] = DB::table('exam_questions')
                ->where('exam_id', $examId)
                ->pluck('points', 'question_id')
                ->map(fn ($points) => (float) ($points ?? 1))
                ->all();
        }

        $points = $this->examQuestionPoints[$examId];

        if (! empty($allowedIds) && is_array($allowedIds)) {
            $allowed = array_flip(array_map('intval', $allowedIds));
            $points = array_intersect_key($points, $allowed);
        }

        return round(array_sum($points), 2);
    }

    private function resultStatus(ExamAttempt $attempt): string
    {
        if ($attempt->status !== 'completed') {
            return 'Incomplete';
        }

        return $attempt->getEffectivePassed() ? 'Passed' : 'Failed';
    }

    private function writeHeader($sheet, array $headers): void
    {
        $sheet->fromArray($headers, null, 'A1');
        $sheet->getStyle('A1:' . $sheet->getHighestColumn() . '1')->getFont()->setBold(true);
        $sheet->getStyle('A1:' . $sheet->getHighestColumn() . '1')->getFill()
            ->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('594FB6');
        $sheet->getStyle('A1:' . $sheet->getHighestColumn() . '1')->getFont()->getColor()->setRGB('FFFFFF');
        foreach (range('A', $sheet->getHighestColumn()) as $col) {
            $sheet->getColumnDimension($col)->setAutoSize(true);
        }
        $sheet->freezePane('A2');
    }

    private function safe($value): string
    {
        if (!is_string($value)) {
            return (string) $value;
        }
        // Prevent spreadsheet formula injection from user-controlled text.
        if ($value !== '' && in_array(substr($value, 0, 1), ['=', '+', '-', '@', "\t", "\r"], true)) {
            return "'" . $value;
        }
        return $value;
    }
}
