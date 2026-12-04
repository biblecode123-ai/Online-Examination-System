<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class StudyPlanTarget extends Model
{
    use HasFactory;

    protected $fillable = [
        'study_plan_id',
        'target_type',
        'course_id',
        'chapter_id',
        'topic_id',
        'sub_topic_id',
    ];

    /**
     * Get the allowed target type values.
     */
    public static function getTargetTypeValues(): array
    {
        return ['course', 'chapter', 'topic', 'sub_topic'];
    }

    /**
     * Boot the model to add validation for single target integrity.
     */
    protected static function booted()
    {
        static::saving(function ($target) {
            // Validate target_type enum
            if ($target->target_type && !in_array($target->target_type, self::getTargetTypeValues())) {
                throw new \InvalidArgumentException("Invalid target_type value. Allowed values: " . implode(', ', self::getTargetTypeValues()));
            }

            // Ensure only one target field is set based on target_type
            $targetType = $target->target_type;
            $courseId = $target->course_id;
            $chapterId = $target->chapter_id;
            $topicId = $target->topic_id;
            $subTopicId = $target->sub_topic_id;

            // Count non-null target fields
            $nonNullCount = 0;
            if ($courseId) $nonNullCount++;
            if ($chapterId) $nonNullCount++;
            if ($topicId) $nonNullCount++;
            if ($subTopicId) $nonNullCount++;

            if ($nonNullCount !== 1) {
                throw new \InvalidArgumentException("Exactly one of course_id, chapter_id, topic_id, or sub_topic_id must be set based on target_type.");
            }

            // Validate that the correct field is set for the target_type
            switch ($targetType) {
                case 'course':
                    if (!$courseId || $chapterId || $topicId || $subTopicId) {
                        throw new \InvalidArgumentException("For target_type 'course', only course_id should be set.");
                    }
                    break;
                case 'chapter':
                    if ($courseId || !$chapterId || $topicId || $subTopicId) {
                        throw new \InvalidArgumentException("For target_type 'chapter', only chapter_id should be set.");
                    }
                    break;
                case 'topic':
                    if ($courseId || $chapterId || !$topicId || $subTopicId) {
                        throw new \InvalidArgumentException("For target_type 'topic', only topic_id should be set.");
                    }
                    break;
                case 'sub_topic':
                    if ($courseId || $chapterId || $topicId || !$subTopicId) {
                        throw new \InvalidArgumentException("For target_type 'sub_topic', only sub_topic_id should be set.");
                    }
                    break;
            }
        });
    }

    public function studyPlan(): BelongsTo
    {
        return $this->belongsTo(StudyPlan::class);
    }

    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class);
    }

    public function chapter(): BelongsTo
    {
        return $this->belongsTo(Chapter::class);
    }

    public function topic(): BelongsTo
    {
        return $this->belongsTo(Topic::class);
    }

    public function subTopic(): BelongsTo
    {
        return $this->belongsTo(SubTopic::class, 'sub_topic_id');
    }

    public function tasks(): HasMany
    {
        return $this->hasMany(StudyPlanTask::class, 'study_plan_target_id');
    }
}
