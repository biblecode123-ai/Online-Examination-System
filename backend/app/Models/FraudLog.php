<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class FraudLog extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'fraud_type',
        'severity',
        'details',
        'points_deducted',
        'is_resolved',
    ];

    protected $casts = [
        'details' => 'array',
        'points_deducted' => 'integer',
        'is_resolved' => 'boolean',
    ];

    /**
     * Get the user that owns the fraud log.
     */
    public function user()
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Scope to get unresolved fraud logs.
     */
    public function scopeUnresolved($query)
    {
        return $query->where('is_resolved', false);
    }

    /**
     * Scope to get logs by severity.
     */
    public function scopeBySeverity($query, $severity)
    {
        return $query->where('severity', $severity);
    }

    /**
     * Scope to get logs by fraud type.
     */
    public function scopeByType($query, $fraudType)
    {
        return $query->where('fraud_type', $fraudType);
    }

    /**
     * Scope to get high severity or critical logs.
     */
    public function scopeHighPriority($query)
    {
        return $query->whereIn('severity', ['high', 'critical']);
    }
}
