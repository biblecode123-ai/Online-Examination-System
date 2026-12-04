<?php

namespace App\Support;

/**
 * Academic-year normalization for exam `academic_year` labels.
 *
 * The column is free text, so API clients (CMS bulk bar, hand-rolled scripts,
 * imports) can write "2017 E.C.", "2017 EC", "2017" or "2017/18" for the same
 * Ethiopian-calendar year. Canonicalizing at the server boundary keeps the
 * student-facing department year tabs — which group by the numeric core —
 * from splitting one year across near-duplicate labels.
 *
 * This mirrors `ofijan-cms/src/lib/academic-year.ts` and the frontend's
 * `shared/lib/academicYear.ts`; all three surfaces must group identically.
 */
final class AcademicYear
{
    /**
     * Grouping key for an academic-year label.
     *
     * - First run of digits wins: "2017 E.C." / "2017 EC" / "2017/18" → "2017".
     * - Labels with no digits at all keep a trimmed, lower-cased text key so
     *   genuinely distinct text labels ("Foundation") still group sensibly.
     * - Returns null for empty/whitespace input (treated as unclassified).
     */
    public static function key(?string $raw): ?string
    {
        if ($raw === null) {
            return null;
        }

        $trimmed = trim($raw);
        if ($trimmed === '') {
            return null;
        }

        if (preg_match('/\d+/', $trimmed, $m) === 1) {
            return $m[0];
        }

        return strtolower((string) preg_replace('/\s+/', ' ', $trimmed));
    }

    /**
     * Normalize raw input into a canonical save value.
     *
     * Whitespace is collapsed and a trailing "E.C."-style suffix is upper-cased
     * (ec → E.C.) so hand-typed variants converge on one display form while
     * the numeric core — what the year tabs actually key on — is untouched.
     * Returns "" (not null) for whitespace-only input, matching the TS helper;
     * the caller decides whether that means "clear the field".
     */
    public static function normalize(?string $raw): string
    {
        if ($raw === null) {
            return '';
        }

        $collapsed = (string) preg_replace('/\s+/', ' ', trim($raw));
        if ($collapsed === '') {
            return '';
        }

        $normalized = preg_replace_callback(
            '/\b([0-9]{3,4})\s*e\.?\s*c\.?\s*$/i',
            fn (array $m): string => $m[1] . ' E.C.',
            $collapsed
        );

        return (string) $normalized;
    }

    /**
     * Canonicalize an `academic_year` payload value for persistence.
     *
     * Whitespace-only input is treated as an explicit clear (null), so both
     * "clear the year" and an accidental blank from a client normalize to the
     * same stored state. Returns null when the field should stay untouched
     * (key absent) — the caller distinguishes absent vs null via array_key_exists.
     *
     * @return string|null
     */
    public static function canonicalValue(mixed $raw): ?string
    {
        if (! is_string($raw)) {
            // Non-string scalars pass through untouched; validation upstream
            // already rejects non-string types for this field.
            return is_scalar($raw) && $raw !== null ? (string) $raw : null;
        }

        $normalized = self::normalize($raw);

        return $normalized === '' ? null : $normalized;
    }
}
