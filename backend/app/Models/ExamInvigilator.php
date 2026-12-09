<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * A teacher assigned to supervise an examination.
 */
class ExamInvigilator extends Model
{
    public const ROLE_LEAD = 'lead';
    public const ROLE_INVIGILATOR = 'invigilator';

    public const STATUS_PENDING = 'pending';
    public const STATUS_ACCEPTED = 'accepted';
    public const STATUS_DECLINED = 'declined';
    public const STATUS_REASSIGNED = 'reassigned';
    public const STATUS_CANCELLED = 'cancelled';
    public const STATUS_COMPLETED = 'completed';

    public const STATUSES = [
        self::STATUS_PENDING,
        self::STATUS_ACCEPTED,
        self::STATUS_DECLINED,
        self::STATUS_REASSIGNED,
        self::STATUS_CANCELLED,
        self::STATUS_COMPLETED,
    ];

    /** Statuses that mean the teacher is expected to supervise. */
    public const ACTIVE_STATUSES = [self::STATUS_PENDING, self::STATUS_ACCEPTED, self::STATUS_COMPLETED];

    protected $fillable = [
        'exam_id',
        'teacher_id',
        'assigned_by',
        'role',
        'status',
        'conflict_override',
        'conflict_override_by',
        'notes',
        'assigned_at',
        'accepted_at',
    ];

    protected $casts = [
        'exam_id' => 'integer',
        'teacher_id' => 'integer',
        'assigned_by' => 'integer',
        'conflict_override' => 'boolean',
        'assigned_at' => 'datetime',
        'accepted_at' => 'datetime',
    ];

    public function exam()
    {
        return $this->belongsTo(Exam::class);
    }

    public function teacher()
    {
        return $this->belongsTo(User::class, 'teacher_id');
    }

    public function assigner()
    {
        return $this->belongsTo(User::class, 'assigned_by');
    }

    public function report()
    {
        return $this->hasOne(ExamInvigilatorReport::class, 'assignment_id');
    }

    public function isLead(): bool
    {
        return $this->role === self::ROLE_LEAD;
    }
}
