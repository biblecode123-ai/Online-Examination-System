<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Append-only review trail for an incident. Rows are never edited or deleted,
 * so the original report and every later statement stay on record.
 */
class ExamIncidentReview extends Model
{
    public const TYPE_NOTE = 'note';
    public const TYPE_CLARIFICATION_REQUEST = 'clarification_request';
    public const TYPE_CLARIFICATION_RESPONSE = 'clarification_response';
    public const TYPE_STUDENT_RESPONSE = 'student_response';
    public const TYPE_FORWARD = 'forward';
    public const TYPE_DECISION = 'decision';
    public const TYPE_STATUS_CHANGE = 'status_change';

    protected $fillable = [
        'incident_id',
        'reviewer_id',
        'review_type',
        'comments',
        'decision',
        'is_supplementary',
    ];

    protected $casts = [
        'incident_id' => 'integer',
        'reviewer_id' => 'integer',
        'is_supplementary' => 'boolean',
    ];

    public function incident()
    {
        return $this->belongsTo(ExamIncident::class, 'incident_id');
    }

    public function reviewer()
    {
        return $this->belongsTo(User::class, 'reviewer_id');
    }
}
