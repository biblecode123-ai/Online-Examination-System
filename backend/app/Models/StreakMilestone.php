<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * Admin-configurable streak milestone. When a student's participation streak
 * reaches required_days, reward_xp is awarded exactly once per streak cycle
 * (idempotency enforced via xp_awards.idempotency_key).
 *
 * Milestones are NOT hardcoded — admins create/edit/enable/disable/order them.
 */
class StreakMilestone extends Model
{
    use HasFactory;

    protected $fillable = [
        'required_days',
        'reward_xp',
        'name',
        'description',
        'is_active',
        'sort_order',
    ];

    protected $casts = [
        'required_days' => 'integer',
        'reward_xp' => 'integer',
        'is_active' => 'boolean',
        'sort_order' => 'integer',
    ];
}
