<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class StudySession extends Model
{
    use HasFactory, SoftDeletes;

    public const STATUS_ACTIVE = 'active';
    public const STATUS_PAUSED = 'paused';
    public const STATUS_COMPLETED = 'completed';
    public const STATUS_EXPIRED = 'expired';

    public const TERMINAL_STATUSES = [self::STATUS_COMPLETED, self::STATUS_EXPIRED];

    protected $fillable = [
        'user_id',
        'study_plan_task_id',
        'study_material_id',
        'session_type',
        'status',
        'started_at',
        'last_activity_at',
        'ended_at',
        'duration_seconds',
        'active_seconds',
        'completion_percentage',
        'progress_percent',
        'metadata',
    ];

    protected $casts = [
        'started_at' => 'datetime',
        'last_activity_at' => 'datetime',
        'ended_at' => 'datetime',
        'duration_seconds' => 'integer',
        'active_seconds' => 'integer',
        'completion_percentage' => 'integer',
        'progress_percent' => 'integer',
        'metadata' => 'array',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function task(): BelongsTo
    {
        return $this->belongsTo(StudyPlanTask::class, 'study_plan_task_id');
    }

    public function material(): BelongsTo
    {
        return $this->belongsTo(StudyMaterial::class, 'study_material_id');
    }

    /**
     * Check if session is in a terminal state (completed/expired).
     */
    public function isTerminal(): bool
    {
        return in_array($this->status, self::TERMINAL_STATUSES, true);
    }

    /**
     * Check if session can accept heartbeats.
     */
    public function canHeartbeat(): bool
    {
        return in_array($this->status, [self::STATUS_ACTIVE, self::STATUS_PAUSED], true);
    }
}
