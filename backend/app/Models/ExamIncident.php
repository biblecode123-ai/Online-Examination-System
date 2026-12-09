<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * A reported examination incident (suspected cheating or other misconduct).
 *
 * An incident is an allegation only. Creating one never changes a score,
 * never fails a student and never removes an attempt.
 */
class ExamIncident extends Model
{
    public const SEVERITY_LOW = 'low';
    public const SEVERITY_MEDIUM = 'medium';
    public const SEVERITY_HIGH = 'high';

    public const STATUS_SUBMITTED = 'submitted';
    public const STATUS_UNDER_REVIEW = 'under_review';
    public const STATUS_AWAITING_STUDENT = 'awaiting_student_response';
    public const STATUS_AWAITING_INVIGILATOR = 'awaiting_invigilator_clarification';
    public const STATUS_FORWARDED = 'forwarded_to_administrator';
    public const STATUS_RESOLVED = 'resolved';
    public const STATUS_DISMISSED = 'dismissed';

    public const STATUSES = [
        self::STATUS_SUBMITTED,
        self::STATUS_UNDER_REVIEW,
        self::STATUS_AWAITING_STUDENT,
        self::STATUS_AWAITING_INVIGILATOR,
        self::STATUS_FORWARDED,
        self::STATUS_RESOLVED,
        self::STATUS_DISMISSED,
    ];

    /** Incident categories offered to invigilators. */
    public const TYPES = [
        'copying_from_another_student',
        'unauthorized_notes_or_textbooks',
        'unauthorized_mobile_phone',
        'communicating_with_students',
        'unauthorized_outside_assistance',
        'impersonation',
        'unauthorized_examination_materials',
        'unauthorized_information_access',
        'sharing_examination_questions',
        'disruptive_behavior',
        'technical_irregularity',
        'other_misconduct',
    ];

    public const TYPE_LABELS = [
        'copying_from_another_student' => 'Copying answers from another student',
        'unauthorized_notes_or_textbooks' => 'Using unauthorized notes or textbooks',
        'unauthorized_mobile_phone' => 'Unauthorized mobile phone usage',
        'communicating_with_students' => 'Communicating with other students',
        'unauthorized_outside_assistance' => 'Receiving unauthorized outside assistance',
        'impersonation' => 'Impersonation',
        'unauthorized_examination_materials' => 'Unauthorized examination materials',
        'unauthorized_information_access' => 'Attempting to access unauthorized information',
        'sharing_examination_questions' => 'Sharing examination questions',
        'disruptive_behavior' => 'Disruptive examination behavior',
        'technical_irregularity' => 'Technical irregularities',
        'other_misconduct' => 'Other examination misconduct',
    ];

    protected $fillable = [
        'reference',
        'exam_id',
        'student_id',
        'invigilator_id',
        'incident_type',
        'severity',
        'incident_datetime',
        'location',
        'description',
        'observed_by_invigilator',
        'action_taken',
        'witnesses',
        'student_response',
        'additional_observations',
        'status',
        'is_allegation_only',
        'reviewed_by',
        'reviewed_at',
        'review_notes',
        'forwarded_by',
        'forwarded_at',
        'decision',
        'decided_by',
        'decided_at',
    ];

    protected $casts = [
        'exam_id' => 'integer',
        'student_id' => 'integer',
        'invigilator_id' => 'integer',
        'incident_datetime' => 'datetime',
        'is_allegation_only' => 'boolean',
        'reviewed_at' => 'datetime',
        'forwarded_at' => 'datetime',
        'decided_at' => 'datetime',
    ];

    public function exam()
    {
        return $this->belongsTo(Exam::class);
    }

    public function student()
    {
        return $this->belongsTo(User::class, 'student_id');
    }

    public function invigilator()
    {
        return $this->belongsTo(User::class, 'invigilator_id');
    }

    public function evidence()
    {
        return $this->hasMany(ExamIncidentEvidence::class, 'incident_id');
    }

    public function reviews()
    {
        return $this->hasMany(ExamIncidentReview::class, 'incident_id')->orderBy('id');
    }

    public function reviewer()
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function typeLabel(): string
    {
        return self::TYPE_LABELS[$this->incident_type] ?? $this->incident_type;
    }
}
