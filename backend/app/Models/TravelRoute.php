<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class TravelRoute extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'university_id',
        'primary_transport',
        'aa_departure_terminal',
        'major_transit_cities',
        'estimated_duration',
        'travel_tips',
        'estimated_cost',
    ];

    protected function casts(): array
    {
        return [
            'major_transit_cities' => 'array',
            'created_at' => 'datetime',
            'updated_at' => 'datetime',
            'deleted_at' => 'datetime',
        ];
    }

    public function university(): BelongsTo
    {
        return $this->belongsTo(University::class);
    }
}
