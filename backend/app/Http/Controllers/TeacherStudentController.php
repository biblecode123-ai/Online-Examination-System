<?php

namespace App\Http\Controllers;

use App\Models\TeacherStudent;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class TeacherStudentController extends Controller
{
    /**
     * List students registered by the authenticated teacher.
     */
    public function index(Request $request)
    {
        $teacher = $request->user();

        $students = TeacherStudent::where('teacher_id', $teacher->id)
            // department_id is part of the select so the CMS can scope the
            // student assignment list to the exam's department.
            ->with(['student:id,name,email,phone_number,avatar,is_active,department_id', 'student.department:id,name'])
            ->join('users', 'users.id', '=', 'teacher_students.student_id')
            ->select('teacher_students.*')
            ->orderBy('users.name')
            ->paginate($request->get('per_page', 10));

        // Attach plan-derived flags (tutorial/premium) so the CMS can badge students
        $students->getCollection()->transform(function ($item) {
            $item->is_tutorial = $item->student ? $item->student->isTutorial() : false;
            $item->is_premium = $item->student ? $item->student->isPremium() : false;
            if ($item->student) {
                $item->student->is_tutorial = $item->is_tutorial;
                $item->student->is_premium = $item->is_premium;
            }
            return $item;
        });

        return response()->json($students);
    }

    /**
     * Register a single student and link to teacher.
     */
    public function store(Request $request)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|email|unique:users,email',
            'password' => 'nullable|string|min:6',
            'phone_number' => 'nullable|string|max:20',
            // The CMS sends the department the teacher picked. Without it the
            // account can sign in but never OPEN an exam: CheckDepartmentAccess
            // answers DEPARTMENT_REQUIRED for every student with no department.
            'department_id' => 'nullable|integer|exists:departments,id',
        ]);

        $teacher = $request->user();

        $result = DB::transaction(function () use ($validated, $teacher) {
            $student = User::create([
                'name' => $validated['name'],
                'email' => $validated['email'],
                'password' => Hash::make($validated['password'] ?? 'password123'),
                'role' => 'student',
                'phone_number' => $validated['phone_number'] ?? null,
                'department_id' => $validated['department_id'] ?? null,
                'is_active' => true,
                // Teacher-created students must set their own password on first
                // login. The temporary value above is a throwaway; the real
                // credential is whatever the teacher supplied (or the default
                // if none was given).
                'must_change_password' => true,
                'password_set_at' => now(),
            ]);

            TeacherStudent::create([
                'teacher_id' => $teacher->id,
                'student_id' => $student->id,
            ]);

            return $student;
        });

        return response()->json([
            'message' => 'Student registered successfully',
            'student' => $result->only(['id', 'name', 'email', 'phone_number', 'department_id', 'is_active']),
        ], 201);
    }

    /**
     * Import students from CSV file or JSON array.
     *
     * CSV format: name,email,password,phone_number
     * JSON format: [{"name":"...", "email":"..."}, ...]
     */
    public function import(Request $request)
    {
        $teacher = $request->user();

        // Handle CSV file upload
        if ($request->hasFile('file')) {
            $request->validate([
                'file' => 'required|file|mimes:csv,txt|max:5120',
            ]);

            return $this->importFromCsv($request->file('file'), $teacher->id);
        }

        // Handle JSON array
        $validated = $request->validate([
            'students' => 'required|array|min:1|max:500',
            'students.*.name' => 'required|string|max:255',
            'students.*.email' => 'required|email',
            'students.*.password' => 'nullable|string|min:6',
            'students.*.phone_number' => 'nullable|string|max:20',
        ]);

        return $this->importFromArray($validated['students'], $teacher->id);
    }

    /**
     * Import students from a CSV file.
     */
    private function importFromCsv($file, $teacherId)
    {
        $path = $file->getRealPath();
        $handle = fopen($path, 'r');
        $imported = [];
        $skipped = [];
        $rowNumber = 0;

        while (($row = fgetcsv($handle)) !== false) {
            $rowNumber++;

            // Skip header row
            if ($rowNumber === 1 && strtolower(trim($row[0])) === 'name') {
                continue;
            }

            if (count($row) < 2) {
                $skipped[] = ['row' => $rowNumber, 'reason' => 'Insufficient columns'];
                continue;
            }

            $name = trim($row[0]);
            $email = trim($row[1]);
            $password = isset($row[2]) && !empty(trim($row[2])) ? trim($row[2]) : 'password123';
            $phone = isset($row[3]) ? trim($row[3]) : null;

            if (empty($name) || empty($email) || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $skipped[] = ['row' => $rowNumber, 'email' => $email, 'reason' => 'Invalid name or email'];
                continue;
            }

            $result = $this->createStudentIfNotExists($name, $email, $password, $phone, $teacherId);

            if ($result['created']) {
                $imported[] = $result['student'];
            } else {
                $skipped[] = ['row' => $rowNumber, 'email' => $email, 'reason' => $result['reason']];
            }
        }

        fclose($handle);

        return response()->json([
            'message' => 'Import completed',
            'imported_count' => count($imported),
            'skipped_count' => count($skipped),
            'imported' => $imported,
            'skipped' => $skipped,
        ]);
    }

    /**
     * Import students from a JSON array.
     */
    private function importFromArray(array $students, $teacherId)
    {
        $imported = [];
        $skipped = [];

        foreach ($students as $index => $data) {
            $name = trim($data['name'] ?? '');
            $email = trim($data['email'] ?? '');
            $password = $data['password'] ?? 'password123';
            $phone = $data['phone_number'] ?? null;

            if (empty($name) || empty($email) || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $skipped[] = ['index' => $index, 'email' => $email, 'reason' => 'Invalid name or email'];
                continue;
            }

            $result = $this->createStudentIfNotExists($name, $email, $password, $phone, $teacherId);

            if ($result['created']) {
                $imported[] = $result['student'];
            } else {
                $skipped[] = ['index' => $index, 'email' => $email, 'reason' => $result['reason']];
            }
        }

        return response()->json([
            'message' => 'Import completed',
            'imported_count' => count($imported),
            'skipped_count' => count($skipped),
            'imported' => $imported,
            'skipped' => $skipped,
        ]);
    }

    /**
     * Create a student user if email doesn't exist, and link to teacher.
     */
    private function createStudentIfNotExists($name, $email, $password, $phone, $teacherId)
    {
        $existingUser = User::where('email', $email)->first();

        if ($existingUser) {
            // If user exists and is already linked to this teacher
            $alreadyLinked = TeacherStudent::where('teacher_id', $teacherId)
                ->where('student_id', $existingUser->id)
                ->exists();

            if ($alreadyLinked) {
                return ['created' => false, 'reason' => 'Student already registered by this teacher'];
            }

            // Link existing user as student
            TeacherStudent::create([
                'teacher_id' => $teacherId,
                'student_id' => $existingUser->id,
            ]);

            return [
                'created' => true,
                'student' => $existingUser->only(['id', 'name', 'email', 'phone_number', 'is_active']),
            ];
        }

        $student = DB::transaction(function () use ($name, $email, $password, $phone, $teacherId) {
            $student = User::create([
                'name' => $name,
                'email' => $email,
                'password' => Hash::make($password),
                'role' => 'student',
                'phone_number' => $phone,
                'is_active' => true,
                'must_change_password' => true,
                'password_set_at' => now(),
            ]);

            TeacherStudent::create([
                'teacher_id' => $teacherId,
                'student_id' => $student->id,
            ]);

            return $student;
        });

        return [
            'created' => true,
            'student' => $student->only(['id', 'name', 'email', 'phone_number', 'is_active']),
        ];
    }

    /**
     * Remove a student from teacher's list.
     */
    public function destroy(Request $request, $studentId)
    {
        $teacher = $request->user();

        $deleted = TeacherStudent::where('teacher_id', $teacher->id)
            ->where('student_id', $studentId)
            ->delete();

        if (!$deleted) {
            return response()->json(['message' => 'Student not found in your list'], 404);
        }

        return response()->json(['message' => 'Student removed from your list']);
    }

    public function search(Request $request)
    {
        $request->validate([
            'q' => 'required|string|min:1',
        ]);

        $teacher = $request->user();
        $query = $request->get('q');

        $students = TeacherStudent::where('teacher_id', $teacher->id)
            ->whereHas('student', function ($q) use ($query) {
                $q->where('name', 'like', "%{$query}%")
                  ->orWhere('email', 'like', "%{$query}%");
            })
            ->with(['student:id,name,email,phone_number,avatar,is_active'])
            ->paginate(10);

        return response()->json($students);
    }
}
