<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * The invigilator's own duty attendance (check-in / check-out).
 */
class ExamInvigilatorAttendance extends Model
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

    protected $table = 'exam_invigilator_attendance';

    protected $fillable = [
        'exam_id',
        'invigilator_id',
        'check_in_at',
        'check_out_at',
        'attendance_status',
        'remarks',
    ];

    protected $casts = [
        'exam_id' => 'integer',
        'invigilator_id' => 'integer',
        'check_in_at' => 'datetime',
        'check_out_at' => 'datetime',
    ];

    public function exam()
    {
        return $this->belongsTo(Exam::class);
    }

    public function invigilator()
    {
        return $this->belongsTo(User::class, 'invigilator_id');
    }
}
