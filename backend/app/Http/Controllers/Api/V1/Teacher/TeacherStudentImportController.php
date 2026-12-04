<?php

namespace App\Http\Controllers\Api\V1\Teacher;

use App\Http\Controllers\Api\V1\BaseController;
use App\Models\Department;
use App\Models\TeacherStudent;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use OpenSpout\Reader\CSV\Reader as CsvReader;
use OpenSpout\Reader\XLSX\Reader as XlsxReader;
use OpenSpout\Writer\XLSX\Writer as XlsxWriter;

/**
 * Bulk student registration for teachers (Excel/CSV).
 *
 * Flow: template → upload preview (row-level validation + ONE-TIME
 * generated credentials) → confirm (chunked, transactional) → report.
 * Passwords are generated server-side, returned exactly once at
 * preview/confirm, stored only as bcrypt hashes with
 * must_change_password=true, and never written to logs or reports
 * beyond that one-time window (report cache TTL 24h, owner-scoped).
 */
class TeacherStudentImportController extends BaseController
{
    private const MAX_ROWS = 500;
    private const MAX_BYTES = 2 * 1024 * 1024; // 2 MB
    private const PREVIEW_TTL_MINUTES = 60;
    private const REPORT_TTL_HOURS = 24;

    /* ── template ────────────────────────────────────────────── */

    public function template(): \Symfony\Component\HttpFoundation\StreamedResponse
    {
        $departments = Department::orderBy('name')->pluck('name');

        return response()->streamDownload(function () use ($departments) {
            $writer = new XlsxWriter();
            $writer->openToBuffer();

            $writer->addRow(['Full Name', 'Department', 'Email', 'Phone']);
            $writer->addRow(['Abebe Kebede', $departments->first() ?? 'Computer Science', 'abebe@example.com', '+251911000001']);
            $writer->addRow(['Fatima Yusuf', $departments->nth(2) ?? $departments->first() ?? 'Computer Science', '', '+251911000002']);

            $writer->addNewSheetAndMakeItCurrent('Departments');
            $writer->addRow(['Valid department names']);
            foreach ($departments as $name) {
                $writer->addRow([$name]);
            }

            $writer->close();
            echo $writer->getBuffer();
        }, 'students-template.xlsx', [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }

    /* ── preview ─────────────────────────────────────────────── */

    public function preview(Request $request): JsonResponse
    {
        $request->validate([
            'file' => 'required|file|mimes:xlsx,xls,csv|max:2048',
        ], [
            'file.mimes' => 'Upload a valid Excel (.xlsx) or CSV file.',
            'file.max' => 'The import file may not exceed 2 MB.',
        ]);

        $file = $request->file('file');
        $extension = strtolower($file->getClientOriginalExtension());

        try {
            $rows = $extension === 'csv'
                ? $this->readCsv($file->getRealPath())
                : $this->readXlsx($file->getRealPath());
        } catch (\Throwable $e) {
            return $this->errorResponse('The file could not be read. Use the downloaded template and try again.', 422);
        }

        if (count($rows) > self::MAX_ROWS + 1) {
            return $this->errorResponse('Too many rows: at most ' . self::MAX_ROWS . ' students per import.', 422);
        }

        $header = array_map(fn ($h) => strtolower(trim((string) $h)), array_shift($rows) ?? []);
        $col = $this->mapHeader($header);

        if ($col['name'] === null || $col['department'] === null) {
            return $this->errorResponse('Missing required columns. The file must contain "Full Name" and "Department" columns.', 422);
        }

        $departments = Department::pluck('id', 'name');
        $existingEmails = [];
        $valid = [];
        $failed = [];
        $seenEmails = [];

        foreach ($rows as $index => $row) {
            $line = $index + 2; // 1-based, after header

            $name = trim((string) ($row[$col['name']] ?? ''));
            $departmentName = trim((string) ($row[$col['department']] ?? ''));
            $email = $col['email'] !== null ? trim((string) ($row[$col['email']] ?? '')) : '';
            $phone = $col['phone'] !== null ? trim((string) ($row[$col['phone']] ?? '')) : '';

            if ($name === '' && $departmentName === '' && $email === '') {
                continue; // fully blank row
            }

            $errors = [];

            if ($name === '' || mb_strlen($name) > 255) {
                $errors['full_name'] = 'Full name is required (max 255 characters).';
            }

            $departmentId = null;
            if ($departmentName === '') {
                $errors['department'] = 'Department is required.';
            } else {
                $departmentId = $departments->get($departmentName);
                if (! $departmentId) {
                    // tolerant case-insensitive fallback
                    $match = $departments->first(fn ($id, $nameKey) => strcasecmp($nameKey, $departmentName) === 0);
                    $departmentId = $match;
                }
                if (! $departmentId) {
                    $errors['department'] = 'Unknown department "' . $departmentName . '".';
                }
            }

            if ($email !== '' && ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $errors['email'] = 'Invalid email address.';
            } elseif ($email !== '') {
                $key = strtolower($email);
                if (isset($seenEmails[$key])) {
                    $errors['email'] = 'Duplicate email within the file (row ' . $seenEmails[$key] . ').';
                } else {
                    $seenEmails[$key] = $line;
                    if (User::where('email', $email)->exists()) {
                        $errors['email'] = 'A user with this email already exists.';
                    }
                }
            }

            if (mb_strlen($phone) > 20) {
                $errors['phone'] = 'Phone number may not exceed 20 characters.';
            }

            if ($errors !== []) {
                $failed[] = ['row' => $line, 'full_name' => $name, 'email' => $email, 'errors' => $errors];
                continue;
            }

            $valid[] = [
                'row' => $line,
                'name' => $name,
                'department_id' => (int) $departmentId,
                'department' => $departmentName,
                'email' => $email !== '' ? $email : null,
                'phone' => $phone !== '' ? $phone : null,
                'password' => $this->generatePassword(),
            ];
        }

        if ($valid === [] && $failed === []) {
            return $this->errorResponse('The file contains no data rows.', 422);
        }

        $token = (string) Str::uuid();
        Cache::put($this->previewKey($token), [
            'teacher_id' => $request->user()->id,
            'rows' => $valid,
        ], now()->addMinutes(self::PREVIEW_TTL_MINUTES));

        return $this->successResponse([
            'token' => $token,
            'summary' => [
                'total_rows' => count($valid) + count($failed),
                'valid' => count($valid),
                'failed' => count($failed),
            ],
            'rows' => $valid, // includes ONE-TIME generated passwords
            'failed_rows' => $failed,
        ], 'Preview ready. Review the generated credentials, then confirm the import.');
    }

    /* ── confirm ─────────────────────────────────────────────── */

    public function confirm(Request $request): JsonResponse
    {
        $request->validate(['token' => 'required|string']);

        $preview = Cache::pull($this->previewKey($request->input('token')));

        if (! $preview || (int) $preview['teacher_id'] !== (int) $request->user()->id) {
            return $this->errorResponse('This preview has expired or does not belong to you. Upload the file again.', 410);
        }

        $teacherId = $request->user()->id;
        $created = [];
        $skipped = [];

        foreach (array_chunk($preview['rows'], 50) as $chunk) {
            DB::transaction(function () use ($chunk, $teacherId, &$created, &$skipped) {
                foreach ($chunk as $row) {
                    if ($row['email'] !== null && User::where('email', $row['email'])->exists()) {
                        $skipped[] = ['row' => $row['row'], 'email' => $row['email'], 'reason' => 'Email was registered meanwhile.'];
                        continue;
                    }

                    $user = User::create([
                        'name' => $row['name'],
                        'email' => $row['email'] ?? (Str::lower(Str::slug($row['name'])) . '.' . Str::lower(Str::random(6)) . '@students.ofijan.local'),
                        'password' => Hash::make($row['password']),
                        'role' => 'student',
                        'role_id' => DB::table('roles')->where('slug', 'student')->value('id'),
                        'department_id' => $row['department_id'],
                        'phone_number' => $row['phone'],
                        'is_active' => true,
                        'must_change_password' => true,
                    ]);

                    TeacherStudent::firstOrCreate(
                        ['teacher_id' => $teacherId, 'student_id' => $user->id]
                    );

                    $created[] = [
                        'row' => $row['row'],
                        'id' => $user->id,
                        'name' => $user->name,
                        'email' => $user->email,
                        'department' => $row['department'],
                        'password' => $row['password'], // one-time
                    ];
                }
            });
        }

        $report = [
            'created_count' => count($created),
            'skipped_count' => count($skipped),
            'failed_count' => 0,
            'created' => $created,
            'skipped' => $skipped,
            'generated_at' => now()->toIso8601String(),
        ];

        $reportToken = (string) Str::uuid();
        Cache::put($this->reportKey($reportToken, $teacherId), $report, now()->addHours(self::REPORT_TTL_HOURS));

        return $this->successResponse($report + ['report_token' => $reportToken], 'Import completed.');
    }

    /* ── report ──────────────────────────────────────────────── */

    public function report(Request $request, string $token): JsonResponse
    {
        $report = Cache::get($this->reportKey($token, $request->user()->id));

        if (! $report) {
            return $this->errorResponse('Import report not found or expired.', 404);
        }

        return $this->successResponse($report);
    }

    /* ── internals ───────────────────────────────────────────── */

    private function previewKey(string $token): string
    {
        return 'teacher_import_preview:' . $token;
    }

    private function reportKey(string $token, int $teacherId): string
    {
        return 'teacher_import_report:' . $teacherId . ':' . $token;
    }

    /** Strong random password; the student must change it at first login. */
    private function generatePassword(): string
    {
        return Str::password(16, true, true, true, false);
    }

    /** @return array{name:?int,department:?int,email:?int,phone:?int} */
    private function mapHeader(array $header): array
    {
        $find = function (array $needles) use ($header) {
            foreach ($header as $i => $h) {
                foreach ($needles as $needle) {
                    if ($h === $needle || str_contains($h, $needle)) {
                        return $i;
                    }
                }
            }

            return null;
        };

        return [
            'name' => $find(['full name', 'name']),
            'department' => $find(['department', 'dept']),
            'email' => $find(['email']),
            'phone' => $find(['phone']),
        ];
    }

    private function readCsv(string $path): array
    {
        $reader = new CsvReader();
        $reader->open($path);

        $rows = [];
        foreach ($reader->getSheetIterator() as $sheet) {
            foreach ($sheet->getRowIterator() as $row) {
                $rows[] = $row->toArray();
            }
            break; // first sheet only
        }
        $reader->close();

        return $rows;
    }

    private function readXlsx(string $path): array
    {
        $reader = new XlsxReader();
        $reader->open($path);

        $rows = [];
        foreach ($reader->getSheetIterator() as $sheet) {
            foreach ($sheet->getRowIterator() as $row) {
                $rows[] = $row->toArray();
            }
            break; // first sheet only
        }
        $reader->close();

        return $rows;
    }
}
