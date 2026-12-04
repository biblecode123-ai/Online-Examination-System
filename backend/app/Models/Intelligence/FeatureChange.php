<?php

namespace App\Models\Intelligence;

use App\Models\BaseModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FeatureChange extends BaseModel
{
    protected $fillable = ['feature_id', 'change_type', 'description', 'change_date'];

    protected $casts = [
        'change_date' => 'date:Y-m-d',
    ];

    public function feature(): BelongsTo
    {
        return $this->belongsTo(CompetitorFeature::class, 'feature_id');
    }
}
