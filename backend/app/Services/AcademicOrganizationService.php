<?php

namespace App\Services;

use App\Models\AcademicLevel;
use App\Models\AcademicSection;
use App\Models\StudentEnrollment;
use App\Models\SystemSetting;
use Illuminate\Support\Collection;

class AcademicOrganizationService
{
    public const SETTING_ENABLED = 'academic_org_enabled';
    public const SETTING_MODELS = 'academic_org_models'; // json array: university, school, exam_prep
    public const SETTING_LEVEL_CONFIG = 'academic_org_level_config';
    public const SETTING_CALENDAR_YEAR = 'academic_calendar_year_requirement'; // required|optional|not_applicable
    public const SETTING_SECTIONS_ENABLED = 'academic_sections_enabled';
    public const SETTING_ENROLLMENT_REQUIRED = 'academic_enrollment_required';
    public const SETTING_MULTIPLE_ENROLLMENTS = 'academic_multiple_enrollments';
    public const SETTING_TRANSFERS_ENABLED = 'academic_transfers_enabled';
    public const SETTING_PROMOTIONS_ENABLED = 'academic_promotions_enabled';
    public const SETTING_TRANSFER_APPROVAL = 'academic_transfer_approval_required';

    public static function isEnabled(): bool
    {
        return (bool) SystemSetting::get(self::SETTING_ENABLED, false);
    }

    public static function calendarYearRequirement(): string
    {
        $v = SystemSetting::get(self::SETTING_CALENDAR_YEAR, 'optional');
        return in_array($v, ['required', 'optional', 'not_applicable'], true) ? $v : 'optional';
    }

    public static function sectionsEnabled(): bool
    {
        return (bool) SystemSetting::get(self::SETTING_SECTIONS_ENABLED, true);
    }

    public static function enrollmentRequired(): bool
    {
        return (bool) SystemSetting::get(self::SETTING_ENROLLMENT_REQUIRED, false);
    }

    public static function multipleEnrollmentsAllowed(): bool
    {
        return (bool) SystemSetting::get(self::SETTING_MULTIPLE_ENROLLMENTS, false);
    }

    public static function transfersEnabled(): bool
    {
        return (bool) SystemSetting::get(self::SETTING_TRANSFERS_ENABLED, true);
    }

    public static function promotionsEnabled(): bool
    {
        return (bool) SystemSetting::get(self::SETTING_PROMOTIONS_ENABLED, true);
    }

    /**
     * Resolve the set of user IDs eligible for an exam given an assignment target.
     *
     * @param string $targetType all|department|level|section|selected
     * @param array $targetIds
     * @return Collection<int>
     */
    public static function resolveEligibleUserIds(string $targetType, array $targetIds = []): Collection
    {
        if ($targetType === 'all') {
            return \App\Models\User::where('is_active', true)->pluck('id');
        }

        if ($targetType === 'selected') {
            return collect($targetIds)->map(fn ($id) => (int) $id)->unique()->values();
        }

        $query = StudentEnrollment::active()->with('user');

        if ($targetType === 'department') {
            $query->whereIn('department_id', $targetIds);
        } elseif ($targetType === 'level') {
            $query->whereIn('academic_level_id', $targetIds);
        } elseif ($targetType === 'section') {
            $query->whereIn('academic_section_id', $targetIds);
        } else {
            return collect();
        }

        return $query->pluck('user_id')->unique()->values();
    }

    /**
     * Whether a user is eligible for an exam given the exam's assignment group.
     */
    public static function userEligibleForExam(\App\Models\User $user, \App\Models\Exam $exam): bool
    {
        // If academic org disabled, fall back to existing exam_students / audience logic.
        if (! self::isEnabled()) {
            return true;
        }

        // Exam-level restriction: check exam_students pivot (existing mechanism).
        // If no group restriction stored, allow.
        $restriction = $exam->academic_assignment ?? null;
        if (empty($restriction) || ! is_array($restriction)) {
            return true;
        }

        $type = $restriction['type'] ?? 'all';
        if ($type === 'all') {
            return true;
        }

        $ids = $restriction['ids'] ?? [];
        $enrollments = $user->enrollments()->active()->get();

        foreach ($enrollments as $en) {
            if ($type === 'department' && in_array($en->department_id, $ids, true)) {
                return true;
            }
            if ($type === 'level' && in_array($en->academic_level_id, $ids, true)) {
                return true;
            }
            if ($type === 'section' && in_array($en->academic_section_id, $ids, true)) {
                return true;
            }
        }

        // Selected students
        if ($type === 'selected' && in_array($user->id, $ids, true)) {
            return true;
        }

        return false;
    }
}
