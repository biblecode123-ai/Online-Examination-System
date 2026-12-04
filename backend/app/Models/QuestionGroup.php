<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class QuestionGroup extends Model
{
    use HasFactory;

    protected $fillable = [
        'exam_id',
        'title',
        'description',
        'order_index',
        'heading_style',
        'numbering_style',
        'passage_id',
    ];

    protected $casts = [
        'order_index' => 'integer',
        'passage_id' => 'integer',
    ];

    /**
     * Get the exam that this group belongs to.
     */
    public function exam()
    {
        return $this->belongsTo(Exam::class);
    }

    /**
     * Get the passage associated with this group.
     */
    public function passage()
    {
        return $this->belongsTo(Passage::class, 'passage_id');
    }

    /**
     * Get the questions in this group.
     */
    public function questions()
    {
        return $this->hasMany(Question::class, 'group_id');
    }

    /**
     * Get all of the group's instructions.
     */
    public function instructions()
    {
        return $this->morphMany(Instruction::class, 'context');
    }
}
