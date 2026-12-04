<?php

namespace App\Policies;

use App\Models\University;
use App\Models\User;

class UniversityPolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, University $university): bool
    {
        return true;
    }

    public function create(User $user): bool
    {
        return $user->hasAnyRole(['admin', 'encoder']);
    }

    public function update(User $user, University $university): bool
    {
        return $user->hasAnyRole(['admin', 'encoder']);
    }

    public function delete(User $user, University $university): bool
    {
        return $user->hasRole('admin');
    }

    public function restore(User $user, University $university): bool
    {
        return $user->hasRole('admin');
    }
}
