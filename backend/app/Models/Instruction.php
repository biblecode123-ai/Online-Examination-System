<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Instruction extends Model
{
    use HasFactory;

    protected $fillable = [
        'content',
        'type',
        'context_type',
        'context_id',
        'order_index',
        'is_active',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'order_index' => 'integer',
    ];

    /**
     * Get the parent context model (Exam, Passage, QuestionGroup, or Question).
     */
    public function context()
    {
        return $this->morphTo();
    }
}
