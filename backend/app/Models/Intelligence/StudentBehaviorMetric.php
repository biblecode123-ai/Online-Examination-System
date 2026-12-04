<?php

namespace App\Models\Intelligence;

use App\Models\BaseModel;
use App\Models\User;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StudentBehaviorMetric extends BaseModel
{
    protected $fillable = ['user_id', 'metric_name', 'value'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
