<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class PointsLedger extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'points',
        'source_type',
        'source_id',
        'meta',
    ];

    protected $casts = [
        'points' => 'integer',
        'source_id' => 'integer',
        'meta' => 'array',
    ];

    /**
     * Get the user that owns the ledger entry.
     */
    public function user()
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Scope to get entries by source type.
     */
    public function scopeBySourceType($query, $sourceType)
    {
        return $query->where('source_type', $sourceType);
    }

    /**
     * Scope to get entries for a specific source.
     */
    public function scopeBySource($query, $sourceType, $sourceId)
    {
        return $query->where('source_type', $sourceType)->where('source_id', $sourceId);
    }

    /**
     * Scope to get entries within a date range.
     */
    public function scopeBetweenDates($query, $startDate, $endDate)
    {
        return $query->whereBetween('created_at', [$startDate, $endDate]);
    }
}
