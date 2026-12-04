<?php

namespace App\Http\Resources;

use Illuminate\Http\Resources\Json\JsonResource;

class UserResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return array|\Illuminate\Contracts\Support\Arrayable|\JsonSerializable
     */
    public function toArray($request)
    {
        $profileFields = [
            'phone_number' => $this->phone_number,
            'gender' => $this->gender,
            'university_id' => $this->university_id,
            'dept_id' => $this->dept_id,
            'department_id' => $this->department_id,
        ];

        $filledFields = collect($profileFields)->filter(fn($v) => !is_null($v) && $v !== '')->count();
        $totalFields = count($profileFields);
        $profileCompletionPercentage = $totalFields > 0 ? round(($filledFields / $totalFields) * 100) : 0;

        return [
            'id' => $this->id,
            'name' => $this->name,
            'email' => $this->email,
            'role' => $this->role_id
                ? ($this->relationLoaded('role')
                    ? ($this->getRelationValue('role')?->name ?? $this->getRelationValue('role')?->slug ?? 'Student')
                    : ($this->role()->first()?->name ?? $this->role()->first()?->slug ?? 'Student'))
                : 'Student',
            'role_slug' => $this->role_id
                ? ($this->relationLoaded('role')
                    ? ($this->getRelationValue('role')?->slug ?? 'student')
                    : ($this->role()->first()?->slug ?? 'student'))
                : 'student',
            'is_active' => (bool) $this->is_active,
            'is_premium' => $this->isPremium(),
            'is_tutorial' => $this->isTutorial(),
            'plan_label' => $this->isTutorial() ? 'tutorial' : ($this->isPremium() ? 'premium' : 'free'),
            'subscription_plan' => $this->activeSubscription()?->plan?->name ?? 'free',
            'premium_expires_at' => $this->premium_expires_at,
            'telegram_username' => $this->telegram_username,
            'telegram_chat_id' => $this->telegram_chat_id,

            // Email verification status (soft intro: surfaced, not enforced).
            'email_verified' => $this->hasVerifiedEmail(),
            'email_verified_at' => $this->email_verified_at,

            // Lockout protection: false = social sign-up that never chose a
            // password (the stored hash is a random throwaway). Drives the
            // "set your password" flow in the profile UI.
            'has_password' => $this->hasPassword(),

            // Second recovery identity for the Telegram unlink guard — the
            // client mirrors the controller's "password OR Google" rule so
            // the Disconnect button can explain itself before the 422.
            'google_linked' => $this->google_id !== null && $this->google_id !== '',

            // Telegram auth identity (Phase 2). Falls back to the legacy
            // users.telegram_user_id column for bot-linked accounts.
            'telegram_linked' => $this->hasLinkedTelegram(),
            'telegram' => $this->whenLoaded('telegramAccount', function () {
                $account = $this->telegramAccount;

                if (! $account && ! empty($this->telegram_user_id)) {
                    // Legacy bot-linked identity (pre-telegram_accounts).
                    return [
                        'telegram_user_id' => $this->telegram_user_id,
                        'username' => $this->telegram_username,
                        'first_name' => null,
                        'last_name' => null,
                        'photo_url' => null,
                        'linked_at' => null,
                    ];
                }

                return $account ? [
                    'telegram_user_id' => $account->telegram_user_id,
                    'username' => $account->telegram_username,
                    'first_name' => $account->telegram_first_name,
                    'last_name' => $account->telegram_last_name,
                    'photo_url' => $account->telegram_photo_url,
                    'linked_at' => $account->linked_at?->toIso8601String(),
                ] : null;
            }),
            'phone_number' => $this->phone_number,
            'gender' => $this->gender,
            'dept_id' => $this->dept_id,
            'department' => $this->dept?->name ?? $this->department,
            'dept' => $this->when($this->relationLoaded('dept') && $this->dept, fn() => [
                'id' => $this->dept->id,
                'name' => $this->dept->name,
                'abbreviation' => $this->dept->abbreviation,
            ]),
            'department_id' => $this->department_id,
            'department_detail' => $this->when($this->relationLoaded('department') && $this->department, fn() => [
                'id' => $this->department->id,
                'name' => $this->department->name,
                'abbreviation' => $this->department->abbreviation,
            ]),
            'university_id' => $this->university_id,
            // NOTE: users has a legacy `university` string COLUMN that shadows
            // the university() relation ($this->university resolves to the
            // column, null). Read the loaded relation explicitly so the
            // university object is actually returned when set.
            'university' => $this->when($this->relationLoaded('university') && $this->getRelationValue('university'), fn() => [
                'id' => $this->getRelationValue('university')->id,
                'name_en' => $this->getRelationValue('university')->name_en,
                'name_am' => $this->getRelationValue('university')->name_am,
                'slug' => $this->getRelationValue('university')->slug,
                'institution_type' => $this->getRelationValue('university')->institution_type,
            ]),
            'profile_completion_percentage' => $profileCompletionPercentage,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
            
            // Include relationships when loaded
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
                        'category_id' => $preference->category_id,
                        'category_name' => $preference->category?->name,
                        'department_id' => $preference->department_id,
                        'department_name' => $preference->department?->name,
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
