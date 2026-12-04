<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * App\Models\StudentTestimonial
 *
 * @property int $id
 * @property int $student_id
 * @property string $testimonial
 * @property int $rating
 * @property bool $is_approved
 * @property bool $is_featured
 * @property string|null $student_name
 * @property string|null $student_avatar
 * @property string|null $course_or_exam
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property \Illuminate\Support\Carbon|null $deleted_at
 * @property-read \App\Models\User $student
 * @method static \Illuminate\Database\Eloquent\Builder|StudentTestimonial approved()
 * @method static \Illuminate\Database\Eloquent\Builder|StudentTestimonial featured()
 * @method static \Database\Factories\StudentTestimonialFactory factory($count = null, $state = [])
 * @method static \Illuminate\Database\Eloquent\Builder|StudentTestimonial newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|StudentTestimonial newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|StudentTestimonial pending()
 * @method static \Illuminate\Database\Eloquent\Builder|StudentTestimonial query()
 * @method static \Illuminate\Database\Eloquent\Builder|StudentTestimonial whereCourseOrExam($value)
 * @method static \Illuminate\Database\Eloquent\Builder|StudentTestimonial whereCreatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder|StudentTestimonial whereDeletedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder|StudentTestimonial whereId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|StudentTestimonial whereIsApproved($value)
 * @method static \Illuminate\Database\Eloquent\Builder|StudentTestimonial whereIsFeatured($value)
 * @method static \Illuminate\Database\Eloquent\Builder|StudentTestimonial whereRating($value)
 * @method static \Illuminate\Database\Eloquent\Builder|StudentTestimonial whereStudentAvatar($value)
 * @method static \Illuminate\Database\Eloquent\Builder|StudentTestimonial whereStudentId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|StudentTestimonial whereStudentName($value)
 * @method static \Illuminate\Database\Eloquent\Builder|StudentTestimonial whereTestimonial($value)
 * @method static \Illuminate\Database\Eloquent\Builder|StudentTestimonial whereUpdatedAt($value)
 * @mixin \Eloquent
 */
class StudentTestimonial extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'student_id',
        'testimonial',
        'rating',
        'is_approved',
        'is_featured',
        'student_name',
        'student_avatar',
        'course_or_exam',
    ];

    protected $casts = [
        'student_id' => 'integer',
        'rating' => 'integer',
        'is_approved' => 'boolean',
        'is_featured' => 'boolean',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
        'deleted_at' => 'datetime',
    ];

    /**
     * Get the student that owns the testimonial.
     */
    public function student()
    {
        return $this->belongsTo(User::class, 'student_id');
    }

    /**
     * Get the display name for the student.
     */
    public function getDisplayNameAttribute(): string
    {
        return $this->student_name ?: ($this->student ? $this->student->name : 'Anonymous');
    }

    /**
     * Get the display avatar for the student.
     */
    public function getDisplayAvatarAttribute(): ?string
    {
        return $this->student_avatar ?: ($this->student ? $this->student->avatar : null);
    }

    /**
     * Get formatted rating with stars.
     */
    public function getFormattedRatingAttribute(): string
    {
        return str_repeat('&#9733;', $this->rating) . str_repeat('&#9734;', 5 - $this->rating);
    }

    /**
     * Scope to get only approved testimonials.
     */
    public function scopeApproved($query)
    {
        return $query->where('is_approved', true);
    }

    /**
     * Scope to get only featured testimonials.
     */
    public function scopeFeatured($query)
    {
        return $query->where('is_featured', true);
    }

    /**
     * Scope to get only pending testimonials.
     */
    public function scopePending($query)
    {
        return $query->where('is_approved', false);
    }

    /**
     * Scope to get testimonials by rating.
     */
    public function scopeByRating($query, $rating)
    {
        return $query->where('rating', $rating);
    }

    /**
     * Scope to get testimonials by course/exam.
     */
    public function scopeByCourse($query, $course)
    {
        return $query->where('course_or_exam', $course);
    }

    /**
     * Approve the testimonial.
     */
    public function approve(): bool
    {
        return $this->update(['is_approved' => true]);
    }

    /**
     * Feature the testimonial.
     */
    public function feature(): bool
    {
        return $this->update(['is_featured' => true]);
    }

    /**
     * Unfeature the testimonial.
     */
    public function unfeature(): bool
    {
        return $this->update(['is_featured' => false]);
    }

    /**
     * Check if testimonial is approved.
     */
    public function isApproved(): bool
    {
        return $this->is_approved;
    }

    /**
     * Check if testimonial is featured.
     */
    public function isFeatured(): bool
    {
        return $this->is_featured;
    }
}
