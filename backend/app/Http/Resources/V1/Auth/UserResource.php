<?php

namespace App\Http\Resources\V1\Auth;

use Illuminate\Http\Resources\Json\JsonResource;

class UserResource extends JsonResource
{
    public function toArray($request)
    {
        $profileFields = [
            'phone_number' => $this->phone_number,
            'gender' => $this->gender,
            'university_id' => $this->university_id,
            'department_id' => $this->department_id,
        ];

        $filledFields = collect($profileFields)->filter(fn($v) => !is_null($v) && $v !== '')->count();
        $totalFields = count($profileFields);
        $profileCompletionPercentage = $totalFields > 0 ? round(($filledFields / $totalFields) * 100) : 0;

        return [
            'id' => $this->id,
            'name' => $this->name,
            'email' => $this->email,
            'role' => $this->role_id ? ($this->role?->name ?? $this->role?->slug ?? 'Student') : 'Student',
            'role_slug' => $this->role_id ? ($this->role?->slug ?? 'student') : 'student',
            'is_active' => (bool) $this->is_active,
            'is_premium' => (bool) $this->is_premium,
            'premium_expires_at' => $this->premium_expires_at,
            // Lockout protection: false = social sign-up that never chose a password.
            'has_password' => $this->hasPassword(),
            // Second recovery identity for the Telegram unlink guard.
            'google_linked' => $this->google_id !== null && $this->google_id !== '',
            'telegram_username' => $this->telegram_username,
            'telegram_chat_id' => $this->telegram_chat_id,
            'phone_number' => $this->phone_number,
            'gender' => $this->gender,
            'department_id' => $this->department_id,
            'department' => $this->when($this->relationLoaded('department') && $this->department, fn() => [
                'id' => $this->department->id,
                'name' => $this->department->name,
            ]),
            'university_id' => $this->university_id,
            'university' => $this->when($this->relationLoaded('university') && $this->university, fn() => [
                'id' => $this->university->id,
                'name_en' => $this->university->name_en,
                'name_am' => $this->university->name_am,
                'slug' => $this->university->slug,
                'institution_type' => $this->university->institution_type,
            ]),
            'profile_completion_percentage' => $profileCompletionPercentage,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,

            'questions' => $this->whenLoaded('questions', function () {
                return $this->questions->map(function ($question) {
                    return [
                        'id' => $question->id,
                        'question_text' => $question->question_text,
                        'question_type' => $question->question_type,
                        'approved' => $question->approved,
                        'created_at' => $question->created_at,
                    ];
                });
            }),

            'exams' => $this->whenLoaded('exams', function () {
                return $this->exams->map(function ($exam) {
                    return [
                        'exam_title' => $exam->exam_title,
                        'total_time' => $exam->total_time,
                    ];
                });
            }),

            'exam_attempts' => $this->whenLoaded('examAttempts', function () {
                return $this->examAttempts->map(function ($attempt) {
                    return [
                        'id' => $attempt->id,
                        'exam_id' => $attempt->exam_id,
                        'exam_mode_id' => $attempt->exam_mode_id,
                        'mode' => $attempt->examMode ? $attempt->examMode->name : null,
                        'score' => $attempt->score,
                        'start_time' => $attempt->start_time,
                        'end_time' => $attempt->end_time,
                    ];
                });
            }),

            'student_exam_preferences' => $this->whenLoaded('studentExamPreferences', function () {
                return $this->studentExamPreferences->map(function ($preference) {
                    return [
                        'id' => $preference->id,
                        'preferred_difficulty' => $preference->preferred_difficulty,
                        'preferred_topics' => $preference->preferred_topics,
                        'preferred_time_limit' => $preference->preferred_time_limit,
                        'notification_settings' => $preference->notification_settings,
                    ];
                });
            }),

            'student_activity_logs' => $this->whenLoaded('UserActivityLogs', function () {
                return $this->UserActivityLogs->map(function ($log) {
                    return [
                        'id' => $log->id,
                        'activity_type' => $log->activity_type,
                        'reference_id' => $log->reference_id,
                        'description' => $log->description,
                        'created_at' => $log->created_at,
                    ];
                });
            }),
        ];
    }
}
