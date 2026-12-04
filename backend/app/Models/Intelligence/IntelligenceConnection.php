<?php

namespace App\Models\Intelligence;

use App\Models\BaseModel;

class IntelligenceConnection extends BaseModel
{
    protected $fillable = [
        'name',
        'type',
        'api_url',
        'api_token',
        'status',
        'last_sync',
    ];

    protected $casts = [
        'last_sync' => 'datetime',
    ];

    protected $hidden = [
        'api_token',
    ];
}
