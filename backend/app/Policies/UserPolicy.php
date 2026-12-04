<?php

namespace App\Policies;

use App\Models\User;
use Illuminate\Auth\Access\HandlesAuthorization;

/**
 * User Policy - Authorization rules for User resources
 *
 * SECURITY: This policy ensures users can only access and modify their own data
 * unless they have admin privileges.
 */
class UserPolicy
{
    use HandlesAuthorization;

    /**
     * Determine whether the user can view any models.
     * Only admins can view all users.
     */
    public function viewAny(User $user): bool
    {
        return $user->hasRole('admin');
    }

    /**
     * Determine whether the user can view the model.
     * Users can view their own profile, admins can view any user.
     */
    public function view(User $user, User $model): bool
    {
        if ($user->id === $model->id) {
            return true;
        }

        return $user->hasRole('admin');
    }

    /**
     * Determine whether the user can create models.
     * Only admins can create new users.
     */
    public function create(User $user): bool
    {
        return $user->hasRole('admin');
    }

    /**
     * Determine whether the user can update the model.
     * Users can update their own profile, admins can update any user.
     */
    public function update(User $user, User $model): bool
    {
        if ($user->id === $model->id) {
            return true;
        }

        return $user->hasRole('admin');
    }

    /**
     * Determine whether the user can delete the model.
     * Only admins can delete users.
     */
    public function delete(User $user, User $model): bool
    {
        if ($user->id === $model->id) {
            return false;
        }

        return $user->hasRole('admin');
    }

    /**
     * Determine whether the user can update the role.
     * Only admins can change user roles.
     */
    public function updateRole(User $user, User $model): bool
    {
        return $user->hasRole('admin');
    }
}
