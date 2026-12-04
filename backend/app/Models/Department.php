<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Department extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'name',
        'abbreviation',
        'college_id',
        'exam_category_id',
        'description',
    ];

    public function college()
    {
        return $this->belongsTo(College::class);
    }

    public function examCategory()
    {
        return $this->belongsTo(ExamCategory::class);
    }

    public function courses(): BelongsToMany
    {
        return $this->belongsToMany(Course::class, 'course_department')
            ->withTimestamps();
    }

    public function exams()
    {
        return $this->hasMany(Exam::class);
    }

    public function academicLevels()
    {
        return $this->hasMany(AcademicLevel::class, 'department_id');
    }

    public function blueprints()
    {
        return $this->hasMany(Blueprint::class);
    }

    public function studyMaterials()
    {
        return $this->hasMany(StudyMaterial::class);
    }

    public function telegramSetting()
    {
        return $this->hasOne(DepartmentTelegramSetting::class);
    }
}
