<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * App\Models\ExamStudent
 *
 * Explicit exam -> student assignment created by teachers. This table is the
 * authoritative "who may take this exam" record for the Real Exam flow:
 * RealExamService::preflight() consults it, and GET /student/assigned-exams
 * is built from it.
 *
 * @property int $id
 * @property int $exam_id
 * @property int $student_id
 * @property int $assigned_by
 * @property bool $is_active
 * @property-read \App\Models\Exam $exam
 * @property-read \App\Models\User $student
 * @property-read \App\Models\User $assigner
 */
class ExamStudent extends Model
{
    use HasFactory;

    protected $table = 'exam_students';

    protected $fillable = [
        'exam_id',
        'student_id',
        'assigned_by',
        'is_active',
    ];

    protected $casts = [
        'is_active' => 'boolean',
    ];

    public function exam()
    {
        return $this->belongsTo(Exam::class, 'exam_id');
    }

    public function student()
    {
        return $this->belongsTo(User::class, 'student_id');
    }

    public function assigner()
    {
        return $this->belongsTo(User::class, 'assigned_by');
    }
}
