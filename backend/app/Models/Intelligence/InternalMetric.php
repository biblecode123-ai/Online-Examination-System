<?php

namespace App\Models\Intelligence;

use App\Models\BaseModel;

class InternalMetric extends BaseModel
{
    protected $fillable = ['name', 'value', 'recorded_at'];

    protected $casts = [
        'recorded_at' => 'datetime',
        'value' => 'decimal:2',
    ];
}
