<?php

namespace App\Policies;

use App\Models\ExamAttempt;
use App\Models\User;
use Illuminate\Auth\Access\HandlesAuthorization;

/**
 * ExamAttempt Policy - Authorization rules for Exam Attempt resources
 *
 * SECURITY: This policy ensures users can only access their own exam attempts
 * unless they have admin privileges.
 */
class ExamAttemptPolicy
{
    use HandlesAuthorization;

    /**
     * Determine whether the user can view any models.
     * Admins can view all attempts, students can view their own.
     */
    public function viewAny(User $user): bool
    {
        return $user->hasAnyRole(['admin', 'encoder', 'student', 'teacher'])
            || in_array($user->role, ['admin', 'encoder', 'student', 'teacher']);
    }

    /**
     * Determine whether the user can view the model.
     */
    public function view(User $user, ExamAttempt $attempt): bool
    {
        if ($attempt->user_id === $user->id) {
            return true;
        }

        return $user->hasAnyRole(['admin', 'encoder', 'teacher'])
            || in_array($user->role, ['admin', 'encoder', 'teacher']);
    }

    /**
     * Determine whether the user can create models.
     */
    public function create(User $user): bool
    {
        return $user->hasRole('student') || $user->role === 'student';
    }

    /**
     * Determine whether the user can update the model.
     * Only admins can update exam attempts.
     */
    public function update(User $user, ExamAttempt $attempt): bool
    {
        return $user->hasRole('admin') || $user->role === 'admin';
    }

    /**
     * Determine whether the user can delete the model.
     * Only admins can delete exam attempts.
     */
    public function delete(User $user, ExamAttempt $attempt): bool
    {
        return $user->hasRole('admin') || $user->role === 'admin';
    }

    /**
     * Determine whether the user can submit an exam.
     */
    public function submit(User $user, ExamAttempt $attempt): bool
    {
        return $attempt->user_id === $user->id;
    }

    /**
     * Determine whether the user can abandon an exam attempt.
     */
    public function abandon(User $user, ExamAttempt $attempt): bool
    {
        return $attempt->user_id === $user->id;
    }

    /**
     * Determine whether the user can view the result.
     */
    public function viewResult(User $user, ExamAttempt $attempt): bool
    {
        if ($attempt->user_id === $user->id) {
            return true;
        }

        return $user->hasAnyRole(['admin', 'teacher'])
            || in_array($user->role, ['admin', 'teacher']);
    }
}
