<?php

namespace App\Services;

use App\Models\User;

/**
 * Centralized content-access / entitlement service.
 *
 * Audience model:
 *   public   → everyone (Free + Premium + Tutorial)
 *   premium  → Premium + Tutorial (Tutorial is a SUPERSET of Premium)
 *   tutorial → Tutorial only
 *   specific → explicitly assigned student(s) via audience_assignments
 *
 * All content access decisions funnel through here so the rules live in one
 * place and can be reused for any future content type (quizzes, videos, …).
 */
class EntitlementService
{
    /** Staff roles that manage content and bypass audience restrictions. */
    public const STAFF_ROLES = ['admin', 'encoder', 'teacher'];

    /**
     * Check whether a user may access content with the given audience.
     *
     * @param  User|null  $user  the acting user (null = unauthenticated guest)
     * @param  string  $audience  the content's audience value
     * @param  mixed|null  $model  the content model (required for 'specific')
     */
    public static function canAccess(?User $user, string $audience, $model = null): bool
    {
        // Public is accessible by everyone, including guests — UNLESS the
        // content is flagged premium. Premium exams/notes keep audience=public
        // so they stay discoverable in every list, but opening one (exam
        // questions, note stream) still requires an active plan. Staff bypass.
        if ($audience === 'public') {
            $flaggedPremium = $model !== null && (bool) ($model->is_premium ?? false);

            if (! $flaggedPremium) {
                return true;
            }

            if ($user && static::isStaff($user)) {
                return true;
            }

            // Premium EXAMS are previewable, not sealed: a signed-in student
            // keeps access (the question list is capped by ExamAccessService)
            // and guests get the free 10-question budget. Locked questions are
            // simply never returned, so no solution data leaks.
            if ($model instanceof \App\Models\Exam) {
                return static::canOpenPremiumExam($user);
            }

            if (! $user) {
                return false;
            }

            // Department Premium eligibility: premium entitlements are also
            // refused while the student's department has not reached the
            // available-question threshold (Premium cannot be sold there).
            // Tutorial students and staff are unaffected.
            if (! static::premiumAvailable($user)) {
                return false;
            }

            return $user->isPremium() || $user->isTutorial();
        }

        // Staff (admin/encoder/teacher) manage content — always allowed.
        if ($user && static::isStaff($user)) {
            return true;
        }

        if (! $user) {
            return false;
        }

        switch ($audience) {
            case 'premium':
                // Premium exams: opening the exam (detail, attempt, question
                // preview) is allowed — the question CAP for non-Premium
                // students lives in ExamAccessService, and a department below
                // the Premium threshold has no Premium wall at all. Other
                // premium content (notes, materials) keeps the strict rule.
                if ($model instanceof \App\Models\Exam) {
                    return static::canOpenPremiumExam($user);
                }

                // Tutorial students inherit ALL premium entitlements, but a
                // department below the Premium question threshold (and not on
                // the Tutorial package) must not use premium content — the
                // same rule that blocks its subscriptions.
                if (! static::premiumAvailable($user)) {
                    return false;
                }

                return $user->isPremium() || $user->isTutorial();

            case 'tutorial':
                return $user->isTutorial();

            case 'specific':
                return $model && method_exists($model, 'isAssignedToUser') && $model->isAssignedToUser($user);

            default:
                return false;
        }
    }

    /**
     * The audience values a user may SEE in list endpoints.
     * 'specific' content is handled separately (assigned students only) via
     * applyAudienceFilter.
     */
    public static function visibleAudiences(?User $user): array
    {
        $audiences = ['public'];

        if ($user) {
            if ($user->isTutorial()) {
                $audiences[] = 'premium';
                $audiences[] = 'tutorial';
            } elseif ($user->isPremium()) {
                $audiences[] = 'premium';
            }
        }

        return $audiences;
    }

    /**
     * Apply audience filtering to a content query (list endpoints).
     * Excludes content the user cannot see; includes audience=specific rows
     * the user is explicitly assigned to.
     */
    public static function applyAudienceFilter($query, ?User $user)
    {
        // Staff see everything.
        if ($user && static::isStaff($user)) {
            return $query;
        }

        $visible = static::visibleAudiences($user);

        return $query->where(function ($q) use ($visible, $user) {
            $q->whereIn('audience', $visible);

            if ($user) {
                $q->orWhere(function ($specific) use ($user) {
                    $specific->where('audience', 'specific')
                        ->whereHas('audienceAssignments', fn ($a) => $a->where('user_id', $user->id));
                });
            }
        });
    }

    /**
     * Whether the user is CMS staff (admin/encoder/teacher).
     */
    public static function isStaff(?User $user): bool
    {
        return $user && $user->hasAnyRole(static::STAFF_ROLES);
    }

    /**
     * Whether the requester may OPEN a Premium exam (its questions are then
     * capped by ExamAccessService::decideFor):
     *   - guests: yes — they stop at the free 10-question budget;
     *   - students without a department: no — DEPARTMENT_REQUIRED owns that
     *     case, the premium question keeps its old entitlement answer;
     *   - Premium/Tutorial subscribers: always yes;
     *   - every other student: yes — non-subscribers see the first N
     *     questions (and nothing at all when their department has not
     *     reached the Premium threshold, because Premium does not exist
     *     there yet).
     */
    protected static function canOpenPremiumExam(?User $user): bool
    {
        if ($user === null) {
            return true;
        }

        if (static::isStaff($user)) {
            return true;
        }

        // Subscribers (Premium or Tutorial) always keep their access — the
        // department rule never takes away something they already bought.
        if ($user->isPremium() || $user->isTutorial()) {
            return true;
        }

        return (bool) $user->department_id;
    }

    /**
     * Department Premium availability (see PremiumEligibilityService):
     * premium entitlements may only be used when the student's department
     * has reached the available-question threshold. Users without a
     * department keep the pre-existing behaviour — the DEPARTMENT_REQUIRED
     * rule covers them separately.
     */
    protected static function premiumAvailable(User $user): bool
    {
        return \App\Services\PremiumEligibilityService::premiumEntitlementAvailable($user);
    }
}
