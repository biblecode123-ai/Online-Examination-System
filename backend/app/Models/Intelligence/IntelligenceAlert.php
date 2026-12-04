<?php

namespace App\Models\Intelligence;

use App\Models\BaseModel;

class IntelligenceAlert extends BaseModel
{
    protected $fillable = ['message', 'severity', 'is_read', 'category', 'competitor_id'];

    protected $casts = [
        'is_read' => 'boolean',
    ];
}
