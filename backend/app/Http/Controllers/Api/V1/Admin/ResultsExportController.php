<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Models\AcademicLevel;
use App\Models\AcademicSection;
use App\Models\Exam;
use App\Models\ExamAttempt;
use App\Models\User;
use Illuminate\Http\Request;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ResultsExportController extends Controller
{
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
            ->with(['user', 'exam', 'exam.category', 'exam.department']);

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

        $attempts = $query->orderBy('created_at', 'desc')->get();

        $spreadsheet = new Spreadsheet();

        // Sheet 1: Examination Results (detailed)
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Examination Results');

        $headers = [
            'No.', 'Student ID', 'Student Name', 'Department', 'Academic Level',
            'Academic Year', 'Section', 'Examination Title', 'Category',
            'Examination Date', 'Total Questions', 'Correct Answers', 'Incorrect Answers',
            'Unanswered', 'Total Marks', 'Obtained Marks', 'Percentage', 'Passing %',
            'Result Status', 'Time Taken (s)', 'Submission Date',
        ];

        $this->writeHeader($sheet, $headers);

        $row = 2;
        $no = 1;
        foreach ($attempts as $attempt) {
            $user = $attempt->user;
            $exam = $attempt->exam;
            $enrollment = $user ? $user->activeEnrollment : null;
            $levelName = $enrollment && $enrollment->academicLevel ? $enrollment->academicLevel->name : '';
            $sectionName = $enrollment && $enrollment->section ? $enrollment->section->name : '';
            $academicYear = $enrollment ? ($enrollment->academic_year ?? '') : '';
            $deptName = $exam && $exam->department ? $exam->department->name : ($user && $user->department ? $user->department->name : '');
            $totalQuestions = $attempt->total_questions ?? 0;
            $correct = $attempt->correct_answers ?? 0;
            $wrong = $attempt->wrong_answers ?? 0;
            $skipped = $attempt->skipped_answers ?? 0;
            $obtained = $attempt->score;
            $passing = $exam ? ($exam->passing_percentage ?? 0) : 0;
            $totalMarks = $totalQuestions > 0 ? $totalQuestions : 0;
            $percentage = ($totalQuestions > 0) ? round(($correct / $totalQuestions) * 100, 2) : 0;

            $values = [
                $no++, $user->id ?? '', $this->safe($user->name ?? ''), $this->safe($deptName), $this->safe($levelName),
                $this->safe($academicYear), $this->safe($sectionName), $this->safe($exam->exam_title ?? ''), $this->safe($exam && $exam->category ? $exam->category->name : ''),
                $exam && $exam->created_at ? $exam->created_at->format('Y-m-d') : '',
                $totalQuestions, $correct, $wrong, $skipped, $totalMarks, $obtained, $percentage, $passing,
                $this->safe($attempt->status), $attempt->time_taken ?? 0,
                $attempt->end_time ? $attempt->end_time->format('Y-m-d H:i:s') : ($attempt->completed_at ? $attempt->completed_at->format('Y-m-d H:i:s') : ''),
            ];
            $sheet->fromArray($values, null, 'A' . $row);
            $row++;
        }
        $lastRow = max($row - 1, 2);
        $sheet->setAutoFilter('A1:U' . $lastRow);
        $sheet->freezePane('A2');

        // Sheet 2: Summary
        $summarySheet = $spreadsheet->createSheet();
        $summarySheet->setTitle('Summary');
        $completed = $attempts->where('status', 'completed');
        $passed = $completed->filter(function ($a) {
            $exam = $a->exam;
            $passing = $exam ? ($exam->passing_percentage ?? 0) : 0;
            return ($a->score ?? 0) >= $passing;
        });
        $failed = $completed->diff($passed);
        $scores = $completed->pluck('score')->filter();
        $totalStudents = $attempts->pluck('user_id')->unique()->count();

        $summaryRows = [
            ['Metric', 'Value'],
            ['Total Students', $totalStudents],
            ['Total Attempts', $attempts->count()],
            ['Completed Attempts', $completed->count()],
            ['Passed', $passed->count()],
            ['Failed', $failed->count()],
            ['Pass Percentage', $completed->count() > 0 ? round(($passed->count() / $completed->count()) * 100, 2) . '%' : '0%'],
            ['Average Score', $scores->count() > 0 ? round($scores->avg(), 2) : 0],
            ['Highest Score', $scores->count() > 0 ? $scores->max() : 0],
            ['Lowest Score', $scores->count() > 0 ? $scores->min() : 0],
        ];
        $r = 1;
        foreach ($summaryRows as $sr) {
            $summarySheet->fromArray($sr, null, 'A' . $r);
            $r++;
        }
        $summarySheet->getStyle('A1:B1')->getFont()->setBold(true);

        // Sheet 3: Section Performance (if academic grouping has data)
        $sectionData = [];
        foreach ($attempts as $attempt) {
            $user = $attempt->user;
            $enrollment = $user ? $user->activeEnrollment : null;
            if (!$enrollment || !$enrollment->academic_section_id) {
                continue;
            }
            $key = $enrollment->academic_section_id;
            if (!isset($sectionData[$key])) {
                $sectionData[$key] = [
                    'department' => $attempt->exam && $attempt->exam->department ? $attempt->exam->department->name : '',
                    'level' => $enrollment->academicLevel ? $enrollment->academicLevel->name : '',
                    'section' => $enrollment->section ? $enrollment->section->name : '',
                    'scores' => [],
                    'pass' => 0,
                    'fail' => 0,
                    'count' => 0,
                ];
            }
            $sectionData[$key]['count']++;
            if ($attempt->status === 'completed') {
                $sectionData[$key]['scores'][] = $attempt->score;
                $exam = $attempt->exam;
                $passing = $exam ? ($exam->passing_percentage ?? 0) : 0;
                if (($attempt->score ?? 0) >= $passing) {
                    $sectionData[$key]['pass']++;
                } else {
                    $sectionData[$key]['fail']++;
                }
            }
        }

        if (!empty($sectionData)) {
            $secSheet = $spreadsheet->createSheet();
            $secSheet->setTitle('Section Performance');
            $this->writeHeader($secSheet, ['Department', 'Academic Level', 'Section', 'Student Count', 'Average Score', 'Pass Count', 'Fail Count', 'Pass Rate']);
            $r = 2;
            foreach ($sectionData as $sd) {
                $avg = count($sd['scores']) > 0 ? round(array_sum($sd['scores']) / count($sd['scores']), 2) : 0;
                $passRate = ($sd['pass'] + $sd['fail']) > 0 ? round(($sd['pass'] / ($sd['pass'] + $sd['fail'])) * 100, 2) . '%' : '0%';
                $secSheet->fromArray([
                    $sd['department'], $sd['level'], $sd['section'], $sd['count'], $avg, $sd['pass'], $sd['fail'], $passRate,
                ], null, 'A' . $r);
                $r++;
            }
        }

        // Sheet 4: Examination Information
        $infoSheet = $spreadsheet->createSheet();
        $infoSheet->setTitle('Examination Information');
        $exam = null;
        if (!empty($filters['exam_id'])) {
            $exam = Exam::with('category')->find($filters['exam_id']);
        }
        $infoRows = [
            ['Field', 'Value'],
            ['Examination Title', $exam ? $exam->exam_title : 'All examinations'],
            ['Examination Category', $exam && $exam->category ? $exam->category->name : 'All'],
            ['Total Marks', $exam ? ($exam->total_questions ?? '') : ''],
            ['Passing Percentage', $exam ? ($exam->passing_percentage ?? '') : ''],
            ['Export Date', now()->format('Y-m-d H:i:s')],
            ['Applied Filters', json_encode($filters)],
        ];
        $r = 1;
        foreach ($infoRows as $ir) {
            $infoSheet->fromArray($ir, null, 'A' . $r);
            $r++;
        }
        $infoSheet->getStyle('A1:B1')->getFont()->setBold(true);

        $writer = new Xlsx($spreadsheet);
        $filename = 'examination_results_' . now()->format('Ymd_His') . '.xlsx';

        $response = new StreamedResponse(function () use ($writer) {
            $writer->save('php://output');
        });
        $response->headers->set('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        $response->headers->set('Content-Disposition', 'attachment; filename="' . $filename . '"');
        $response->headers->set('Cache-Control', 'max-age=0');

        return $response;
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
