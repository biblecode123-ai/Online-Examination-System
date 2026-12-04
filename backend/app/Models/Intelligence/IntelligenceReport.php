<?php

namespace App\Models\Intelligence;

use App\Models\BaseModel;

class IntelligenceReport extends BaseModel
{
    protected $fillable = ['title', 'summary', 'generated_at'];

    protected $casts = [
        'generated_at' => 'datetime',
    ];
}
