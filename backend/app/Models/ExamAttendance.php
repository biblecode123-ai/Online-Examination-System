<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Student attendance for one examination. One row per student per exam.
 */
class ExamAttendance extends Model
{
    public const STATUS_PRESENT = 'present';
    public const STATUS_ABSENT = 'absent';
    public const STATUS_LATE = 'late';
    public const STATUS_EXCUSED = 'excused';
    public const STATUS_LEFT_EARLY = 'left_early';

    public const STATUSES = [
        self::STATUS_PRESENT,
        self::STATUS_ABSENT,
        self::STATUS_LATE,
        self::STATUS_EXCUSED,
        self::STATUS_LEFT_EARLY,
    ];

    protected $table = 'exam_attendance';

    protected $fillable = [
        'exam_id',
        'student_id',
        'status',
        'check_in_at',
        'check_out_at',
        'remarks',
        'recorded_by',
        'corrected_at',
    ];

    protected $casts = [
        'exam_id' => 'integer',
        'student_id' => 'integer',
        'recorded_by' => 'integer',
        'check_in_at' => 'datetime',
        'check_out_at' => 'datetime',
        'corrected_at' => 'datetime',
    ];

    public function exam()
    {
        return $this->belongsTo(Exam::class);
    }

    public function student()
    {
        return $this->belongsTo(User::class, 'student_id');
    }

    public function recorder()
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }
}
