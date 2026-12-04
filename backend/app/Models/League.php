<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A League is an admin-created competition group (e.g. "Science League").
 * Leagues have NO active start/end interval by design — each Quiz owns its
 * own availability window (active_from → active_until). A Quiz may optionally
 * belong to one League; all of that League's quizzes contribute to the same
 * League leaderboard.
 */
class League extends Model
{
    use HasFactory;

    protected $fillable = [
        'name',
        'slug',
        'description',
        'tier_order',
        'min_xp',
        'icon',
        'is_active',
    ];

    protected $casts = [
        'tier_order' => 'integer',
        'min_xp' => 'integer',
        'is_active' => 'boolean',
    ];

    public function exams(): HasMany
    {
        return $this->hasMany(Exam::class, 'league_id');
    }

    public function memberships(): HasMany
    {
        return $this->hasMany(LeagueMembership::class, 'league_id');
    }

    public function leaderboards(): HasMany
    {
        return $this->hasMany(LeagueLeaderboard::class, 'league_id');
    }

    public function xpAwards(): HasMany
    {
        return $this->hasMany(XpAward::class, 'league_id');
    }
}
