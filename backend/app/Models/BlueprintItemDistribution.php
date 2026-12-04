<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BlueprintItemDistribution extends Model
{
    use HasFactory;

    protected $fillable = [
        'blueprint_course_id',
        'cognitive_items',
        'affective_items',
        'psychomotor_items',
        'total_items',
    ];

    public function blueprintCourse(): BelongsTo
    {
        return $this->belongsTo(BlueprintCourse::class);
    }
}
