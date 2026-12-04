<?php

namespace App\Models\Intelligence;

use App\Models\BaseModel;
use Illuminate\Database\Eloquent\Relations\HasMany;

class DigitalChannel extends BaseModel
{
    protected $fillable = ['name', 'type', 'base_url', 'description'];

    public function socialAccounts(): HasMany
    {
        return $this->hasMany(CompetitorSocialAccount::class, 'channel_id');
    }
}
