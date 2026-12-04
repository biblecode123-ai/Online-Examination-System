<?php

namespace App\Models\Intelligence;

use App\Models\BaseModel;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CompetitorCategory extends BaseModel
{
    use SoftDeletes;

    protected $fillable = ['name', 'slug', 'description'];

    public function competitors(): HasMany
    {
        return $this->hasMany(Competitor::class, 'category_id');
    }
}
