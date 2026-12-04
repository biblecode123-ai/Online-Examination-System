<?php

namespace App\Services\RealExam;

use App\Models\Exam;
use Illuminate\Support\Facades\Hash;

/**
 * Real Exam password verification with transparent legacy upgrade.
 *
 * New exams store a one-way bcrypt/argon2 hash in exams.exam_password_hash.
 * Exams created before this feature carry a plaintext (or legacy-encoded)
 * value in exams.password; on the FIRST successful plaintext comparison we
 * re-hash into exam_password_hash and null out the legacy column. Failed
 * comparisons leak nothing and change nothing.
 */
final class RealExamPasswordService
{
    /**
     * Whether this exam requires a password to start.
     */
    public static function requiresPassword(Exam $exam): bool
    {
        return ($exam->exam_password_hash !== null && $exam->exam_password_hash !== '')
            || ($exam->password !== null && $exam->password !== '');
    }

    /**
     * Verify a candidate password. On a successful legacy-plaintext match,
     * transparently upgrades the exam to a hash and clears the plaintext.
     */
    public static function verify(Exam $exam, string $candidate): bool
    {
        // Preferred: one-way hash.
        if ($exam->exam_password_hash) {
            return Hash::check($candidate, $exam->exam_password_hash);
        }

        // Legacy: plaintext column. Constant-time compare to be safe.
        $legacy = (string) ($exam->password ?? '');
        if ($legacy !== '' && hash_equals($legacy, $candidate)) {
            $exam->forceFill([
                'exam_password_hash' => Hash::make($candidate),
                'password' => null,
            ])->saveQuietly();

            return true;
        }

        return false;
    }

    /** Admin/CMS set-or-change. Null clears password protection. */
    public static function setPassword(Exam $exam, ?string $plain): void
    {
        $exam->forceFill([
            'exam_password_hash' => $plain !== null && $plain !== '' ? Hash::make($plain) : null,
            'password' => null,
        ])->saveQuietly();
    }
}
