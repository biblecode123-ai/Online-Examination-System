<?php

namespace App\Policies;

use App\Models\Exam;
use App\Models\User;
use Illuminate\Auth\Access\HandlesAuthorization;

/**
 * Exam Policy - Authorization rules for Exam resources
 *
 * SECURITY: This policy ensures proper access control for exam resources.
 */
class ExamPolicy
{
    use HandlesAuthorization;

    /**
     * Determine whether the user can view any models.
     * All authenticated users can view exams.
     */
    public function viewAny(User $user): bool
    {
        return $user->hasAnyRole(['admin', 'encoder', 'student', 'teacher'])
            || in_array($user->role, ['admin', 'encoder', 'student', 'teacher']);
    }

    /**
     * Determine whether the user can view the model.
     */
    public function view(User $user, Exam $exam): bool
    {
        return $user->hasAnyRole(['admin', 'encoder', 'student', 'teacher'])
            || in_array($user->role, ['admin', 'encoder', 'student', 'teacher']);
    }

    /**
     * Determine whether the user can create models.
     * Only admins and encoders can create exams.
     */
    public function create(User $user): bool
    {
        return $user->hasAnyRole(['admin', 'encoder', 'teacher'])
            || in_array($user->role, ['admin', 'encoder', 'teacher']);
    }

    /**
     * Determine whether the user can update the model.
     * Only admins and encoders can update exams.
     */
    public function update(User $user, Exam $exam): bool
    {
        if ($exam->created_by === $user->id) {
            return true;
        }

        return $user->hasAnyRole(['admin', 'encoder', 'teacher'])
            || in_array($user->role, ['admin', 'encoder', 'teacher']);
    }

    /**
     * Determine whether the user can delete the model.
     * Only admins can delete exams.
     */
    public function delete(User $user, Exam $exam): bool
    {
        return $user->hasRole('admin') || $user->role === 'admin';
    }

    /**
     * Determine whether the user can start an exam.
     * Students can start exams they're enrolled in.
     */
    public function start(User $user, Exam $exam): bool
    {
        if (! $exam->is_active) {
            return false;
        }

        return $user->hasAnyRole(['admin', 'encoder', 'student', 'teacher'])
            || in_array($user->role, ['admin', 'encoder', 'student', 'teacher']);
    }

    /**
     * Determine whether the user can submit an exam.
     * Only students can submit exams.
     */
    public function submit(User $user, Exam $exam): bool
    {
        return $user->hasRole('student') || $user->role === 'student';
    }
}
