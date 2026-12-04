<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class RepeatedQuestionGroup extends Model
{
    use HasFactory;

    protected $fillable = [
        'reference_question_id',
        'department_id',
        'similarity_type',
        'confidence_score',
        'status',
    ];

    public function referenceQuestion()
    {
        return $this->belongsTo(Question::class, 'reference_question_id');
    }

    public function occurrences()
    {
        return $this->hasMany(RepeatedQuestionOccurrence::class, 'group_id');
    }
}
