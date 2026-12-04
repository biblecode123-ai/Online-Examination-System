<?php

namespace App\Policies\Affiliate;

use App\Models\Affiliate\AffiliatePromoter;
use App\Models\User;
use Illuminate\Auth\Access\HandlesAuthorization;

class AffiliatePromoterPolicy
{
    use HandlesAuthorization;

    public function viewAny(User $user): bool
    {
        return $user->hasRole('admin');
    }

    public function view(User $user, AffiliatePromoter $promoter): bool
    {
        if ($user->hasRole('admin')) {
            return true;
        }
        return $promoter->user_id === $user->id;
    }

    public function create(User $user): bool
    {
        return $user->hasRole('admin');
    }

    public function update(User $user, AffiliatePromoter $promoter): bool
    {
        if ($user->hasRole('admin')) {
            return true;
        }
        return $promoter->user_id === $user->id;
    }

    public function delete(User $user, AffiliatePromoter $promoter): bool
    {
        return $user->hasRole('admin');
    }

    public function activate(User $user): bool
    {
        return $user->hasRole('admin');
    }

    public function suspend(User $user): bool
    {
        return $user->hasRole('admin');
    }

    public function restore(User $user): bool
    {
        return $user->hasRole('admin');
    }
}
