<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * App\Models\TeacherStudent
 *
 * Links a teacher to the students they registered. The table column is
 * student_id (see 2026_06_05_02_093322_create_teacher_students_table); an
 * earlier version of this model filled 'user_id', which silently dropped the
 * student reference on every TeacherStudent::create() call.
 *
 * @property int $id
 * @property int $teacher_id
 * @property int $student_id
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property \Illuminate\Support\Carbon|null $deleted_at
 * @property-read \App\Models\User $student
 * @property-read \App\Models\User $teacher
 * @method static \Illuminate\Database\Eloquent\Builder|TeacherStudent newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|TeacherStudent newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|TeacherStudent whereTeacherId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|TeacherStudent whereStudentId($value)
 * @mixin \Eloquent
 */
class TeacherStudent extends Model
{
    use HasFactory, SoftDeletes;

    protected $table = 'teacher_students';

    protected $fillable = [
        'teacher_id',
        'student_id',
    ];

    public function teacher()
    {
        return $this->belongsTo(User::class, 'teacher_id');
    }

    public function student()
    {
        return $this->belongsTo(User::class, 'student_id');
    }

    /**
     * Legacy alias kept for older callers that eager-loaded 'user'.
     */
    public function user()
    {
        return $this->belongsTo(User::class, 'student_id');
    }
}
