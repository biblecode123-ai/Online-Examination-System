<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Backfill department_id for existing users by matching their `department`
     * string column against the `departments` table (by name or abbreviation).
     *
     * Matching priority:
     * 1. Exact case-insensitive match on department name
     * 2. Exact case-insensitive match on department abbreviation
     * 3. For pipe-separated names (e.g. "Management || Business Administration"), try each part
     * 4. Partial/contains match as a last resort (note: first match wins, may misassign)
     */
    public function up(): void
    {
        // Cache all departments for fast lookup
        $departments = DB::table('departments')
            ->select('id', 'name', 'abbreviation')
            ->get();

        if ($departments->isEmpty()) {
            echo "[2026_07_26_000002] No departments found in the database. Skipping backfill.\n";
            return;
        }

        $updatedCount = 0;

        // Use chunkById to handle large user sets without excessive memory usage
        DB::table('users')
            ->whereNotNull('department')
            ->where('department', '!=', '')
            ->whereNull('department_id')
            ->select('id', 'department')
            ->orderBy('id')
            ->chunkById(500, function ($users) use ($departments, &$updatedCount) {
                foreach ($users as $user) {
                    $departmentId = $this->findDepartmentId($user->department, $departments);

                    if ($departmentId !== null) {
                        DB::table('users')
                            ->where('id', $user->id)
                            ->update(['department_id' => $departmentId]);

                        $updatedCount++;
                    }
                }
            });

        if ($updatedCount > 0) {
            echo "[2026_07_26_000002] Backfilled department_id for {$updatedCount} users.\n";
        } else {
            echo "[2026_07_26_000002] No users needed department_id backfilling.\n";
        }
    }

    /**
     * Attempt to find a matching department ID for the given department string.
     */
    private function findDepartmentId(string $departmentString, $departments): ?int
    {
        $normalizedInput = $this->normalize($departmentString);

        // Priority 1: Exact match on department name (case-insensitive)
        foreach ($departments as $dept) {
            if ($this->normalize($dept->name) === $normalizedInput) {
                return $dept->id;
            }
        }

        // Priority 2: Exact match on department abbreviation (case-insensitive)
        foreach ($departments as $dept) {
            if ($dept->abbreviation && $this->normalize($dept->abbreviation) === $normalizedInput) {
                return $dept->id;
            }
        }

        // Priority 3: If the department name contains "||" (e.g. "Management || Business Administration || Business Management"),
        // try matching each individual part
        if (str_contains($departmentString, '||')) {
            $parts = explode('||', $departmentString);
            foreach ($parts as $part) {
                $trimmed = $this->normalize(trim($part));
                foreach ($departments as $dept) {
                    if ($this->normalize($dept->name) === $trimmed) {
                        return $dept->id;
                    }
                }
            }
        }

        // Priority 4: Partial match — user's department is contained within a department name
        // or vice versa (e.g. user says "CS" and dept has "Computer Science")
        foreach ($departments as $dept) {
            $deptNormalized = $this->normalize($dept->name);
            if (str_contains($deptNormalized, $normalizedInput) || str_contains($normalizedInput, $deptNormalized)) {
                return $dept->id;
            }

            // Also check abbreviation for partial match
            if ($dept->abbreviation) {
                $abbrNormalized = $this->normalize($dept->abbreviation);
                if (str_contains($abbrNormalized, $normalizedInput) || str_contains($normalizedInput, $abbrNormalized)) {
                    return $dept->id;
                }
            }
        }

        return null;
    }

    /**
     * Normalize a string for comparison: lowercase, trim, remove extra whitespace.
     */
    private function normalize(string $value): string
    {
        return trim(preg_replace('/\s+/', ' ', mb_strtolower($value)));
    }

    /**
     * Reverse the migration.
     *
     * WARNING: This is a data migration — rolling it back is destructive.
     * It resets department_id to null for all users that have a non-empty
     * department string, which would also undo any manual assignments or
     * assignments made by other processes after this migration ran.
     *
     * In practice, if you need to re-run this migration, just run `up()`
     * again — it is idempotent (skips users with non-null department_id).
     */
    public function down(): void
    {
        echo "[2026_07_26_000002] WARNING: Rolling back this data migration is destructive.\n";
        echo "[2026_07_26_000002] This will clear department_id for ALL users with a non-empty department string.\n";
        echo "[2026_07_26_000002] Any manual or post-migration assignments will be lost.\n";

        $count = DB::table('users')
            ->whereNotNull('department')
            ->where('department', '!=', '')
            ->whereNotNull('department_id')
            ->count();

        DB::table('users')
            ->whereNotNull('department')
            ->where('department', '!=', '')
            ->whereNotNull('department_id')
            ->update(['department_id' => null]);

        echo "[2026_07_26_000002] Cleared department_id for {$count} users.\n";
    }
};
