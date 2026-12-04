<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class AIPromptTemplate extends Model
{
    use HasFactory, HasUuids;

    protected $table = 'ai_prompt_templates';

    protected $fillable = [
        'feature',
        'title',
        'system_prompt',
        'user_prompt',
        'variables',
        'version',
        'enabled',
    ];

    protected function casts(): array
    {
        return [
            'variables' => 'array',
            'version' => 'integer',
            'enabled' => 'boolean',
        ];
    }
}
