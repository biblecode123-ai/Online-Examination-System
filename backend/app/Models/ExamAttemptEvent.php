<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ExamAttemptEvent extends Model
{
    protected $fillable = [
        'attempt_id', 'exam_id', 'user_id', 'event_type', 'severity',
        'violation_weight', 'metadata', 'ip_address', 'user_agent', 'occurred_at',
    ];

    protected $casts = [
        'metadata' => 'array',
        'violation_weight' => 'integer',
        'occurred_at' => 'datetime',
    ];
}
