<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Official supervision report submitted by one invigilator for one exam.
 *
 * Submitted content is never overwritten: reviews and clarifications are
 * appended to separate columns/rows, and the report body stays as submitted.
 */
class ExamInvigilatorReport extends Model
{
    public const STATUS_SUBMITTED = 'submitted';
    public const STATUS_UNDER_REVIEW = 'under_review';
    public const STATUS_CLARIFICATION = 'clarification_requested';
    public const STATUS_ACKNOWLEDGED = 'acknowledged';

    public const STATUSES = [
        self::STATUS_SUBMITTED,
        self::STATUS_UNDER_REVIEW,
        self::STATUS_CLARIFICATION,
        self::STATUS_ACKNOWLEDGED,
    ];

    protected $fillable = [
        'exam_id',
        'invigilator_id',
        'assignment_id',
        'total_registered',
        'present_students',
        'absent_students',
        'late_students',
        'excused_students',
        'left_early_students',
        'conducted_successfully',
        'had_interruptions',
        'interruptions_note',
        'had_technical_problems',
        'technical_issues',
        'instructions_followed',
        'suspicious_activities',
        'misconduct_reported',
        'actual_start_time',
        'actual_end_time',
        'general_observations',
        'declaration_confirmed',
        'status',
        'submitted_at',
        'reviewed_by',
        'reviewed_at',
        'review_comments',
        'clarification_request',
        'clarification_requested_at',
        'clarification_requested_by',
        'acknowledged_at',
        'acknowledged_by',
    ];

    protected $casts = [
        'exam_id' => 'integer',
        'invigilator_id' => 'integer',
        'assignment_id' => 'integer',
        'total_registered' => 'integer',
        'present_students' => 'integer',
        'absent_students' => 'integer',
        'late_students' => 'integer',
        'excused_students' => 'integer',
        'left_early_students' => 'integer',
        'conducted_successfully' => 'boolean',
        'had_interruptions' => 'boolean',
        'had_technical_problems' => 'boolean',
        'instructions_followed' => 'boolean',
        'suspicious_activities' => 'boolean',
        'misconduct_reported' => 'boolean',
        'declaration_confirmed' => 'boolean',
        'actual_start_time' => 'datetime',
        'actual_end_time' => 'datetime',
        'submitted_at' => 'datetime',
        'reviewed_at' => 'datetime',
        'clarification_requested_at' => 'datetime',
        'acknowledged_at' => 'datetime',
    ];

    public function exam()
    {
        return $this->belongsTo(Exam::class);
    }

    public function invigilator()
    {
        return $this->belongsTo(User::class, 'invigilator_id');
    }

    public function assignment()
    {
        return $this->belongsTo(ExamInvigilator::class, 'assignment_id');
    }

    public function reviewer()
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }
}
