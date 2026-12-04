<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * App\Models\StudentExamPreference
 *
 * @property int $id
 * @property int $user_id
 * @property int $category_id
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property-read \App\Models\ExamCategory $category
 * @property-read \App\Models\User $student
 * @property-read \App\Models\Topic|null $topic
 * @method static \Illuminate\Database\Eloquent\Builder|StudentExamPreference newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|StudentExamPreference newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|StudentExamPreference query()
 * @method static \Illuminate\Database\Eloquent\Builder|StudentExamPreference whereCategoryId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|StudentExamPreference whereCreatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder|StudentExamPreference whereId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|StudentExamPreference whereUserId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|StudentExamPreference whereUpdatedAt($value)
 * @mixin \Eloquent
 */
class StudentExamPreference extends Model
{
    use HasFactory;

    protected $fillable = [
        'student_id',
        'category_id',
        'department_id',
        'preferred_difficulty',
        'preferred_topics',
        'preferred_time_limit',
        'notification_settings',
    ];

    protected $casts = [
        'preferred_topics' => 'array',
        'notification_settings' => 'array',
    ];

    public function user()
    {
        return $this->belongsTo(User::class, 'student_id');
    }

    public function student()
    {
        return $this->belongsTo(User::class, 'student_id');
    }

    public function category()
    {
        return $this->belongsTo(ExamCategory::class, 'category_id');
    }

    public function department()
    {
        return $this->belongsTo(Department::class, 'department_id');
    }

    public function topic()
    {
        return $this->belongsTo(Topic::class, 'topic_id');
    }
}
