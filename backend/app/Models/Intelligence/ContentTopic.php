<?php

namespace App\Models\Intelligence;

use App\Models\BaseModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ContentTopic extends BaseModel
{
    protected $fillable = ['name', 'content_id'];

    public function content(): BelongsTo
    {
        return $this->belongsTo(CompetitorContent::class, 'content_id');
    }
}
