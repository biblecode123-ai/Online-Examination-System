<?php

namespace App\Http\Resources;

use Illuminate\Http\Resources\Json\JsonResource;

class UserActivityLogResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return array|\Illuminate\Contracts\Support\Arrayable|\JsonSerializable
     */
    public function toArray($request)
    {
        return [
            'id' => $this->id,
            'student_id' => $this->student_id,
            'activity_type' => $this->activity_type,
            'activity_description' => $this->activity_description ?? $this->description ?? null,
            'ip_address' => $this->ip_address,
            'user_agent' => $this->user_agent,
            'session_id' => $this->session_id,
            'duration_seconds' => $this->duration_seconds,
            'metadata' => $this->metadata,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
            
            // Include relationships when loaded
            'student' => $this->whenLoaded('student', function () {
                return [
                    'id' => $this->student->id,
                    'name' => $this->student->name,
                    'email' => $this->student->email,
                    'role' => $this->student->role,
                    'telegram_username' => $this->student->telegram_username,
                ];
            }),
            
            // Computed properties
            'activity_type_label' => $this->getActivityTypeLabel(),
            'duration_formatted' => $this->when($this->duration_seconds, $this->formatDuration($this->duration_seconds)),
            'has_duration' => !empty($this->duration_seconds),
            'has_metadata' => !empty($this->metadata),
            'is_recent' => $this->isRecent(),
            'activity_category' => $this->getActivityCategory(),
            'session_info' => $this->getSessionInfo(),
            'device_info' => $this->getDeviceInfo(),
            
            // Additional metadata for different contexts
            'summary' => $this->when($request->routeIs('student-activity-logs.index'), function () {
                return [
                    'id' => $this->id,
                    'activity_type' => $this->activity_type,
                    'activity_type_label' => $this->getActivityTypeLabel(),
                    'description' => substr($this->activity_description ?? $this->description ?? '', 0, 100),
                    'student_name' => $this->whenLoaded('student', function () {
                        return $this->student->name;
                    }),
                    'created_at' => $this->created_at,
                    'is_recent' => $this->isRecent(),
                    'has_duration' => !empty($this->duration_seconds),
                ];
            }),
            
            'detailed' => $this->when($request->routeIs('student-activity-logs.show'), function () {
                return [
                    'full_description' => $this->activity_description ?? $this->description ?? null,
                    'student_details' => $this->whenLoaded('student'),
                    'technical_info' => [
                        'ip_address' => $this->ip_address,
                        'user_agent' => $this->user_agent,
                        'session_id' => $this->session_id,
                        'has_session' => !empty($this->session_id),
                    ],
                    'duration_info' => [
                        'duration_seconds' => $this->duration_seconds,
                        'duration_formatted' => $this->when($this->duration_seconds, $this->formatDuration($this->duration_seconds)),
                        'has_duration' => !empty($this->duration_seconds),
                    ],
                    'metadata_info' => [
                        'metadata' => $this->metadata,
                        'has_metadata' => !empty($this->metadata),
                        'metadata_count' => is_array($this->metadata) ? count($this->metadata) : 0,
                    ],
                    'activity_classification' => [
                        'type' => $this->activity_type,
                        'type_label' => $this->getActivityTypeLabel(),
                        'category' => $this->getActivityCategory(),
                        'category_label' => $this->getActivityCategoryLabel(),
                    ],
                ];
            }),
            
            'analytics' => $this->when($request->routeIs('student-activity-logs.statistics') || $request->routeIs('student-activity-logs.dashboard'), function () {
                return [
                    'id' => $this->id,
                    'activity_type' => $this->activity_type,
                    'activity_type_label' => $this->getActivityTypeLabel(),
                    'activity_category' => $this->getActivityCategory(),
                    'activity_category_label' => $this->getActivityCategoryLabel(),
                    'student_name' => $this->whenLoaded('student', function () {
                        return $this->student->name;
                    }),
                    'duration_seconds' => $this->duration_seconds,
                    'has_duration' => !empty($this->duration_seconds),
                    'created_at' => $this->created_at,
                    'time_analysis' => [
                        'hour_of_day' => $this->created_at->format('H'),
                        'day_of_week' => $this->created_at->format('l'),
                        'is_weekend' => $this->created_at->isWeekend(),
                        'is_business_hours' => $this->isBusinessHours(),
                    ],
                    'session_analysis' => [
                        'has_session_id' => !empty($this->session_id),
                        'session_id' => $this->session_id,
                        'ip_address' => $this->ip_address,
                    ],
                ];
            }),
            
            'student_view' => $this->when($request->routeIs('student-activity-logs.student'), function () {
                return [
                    'id' => $this->id,
                    'activity_type' => $this->activity_type,
                    'activity_type_label' => $this->getActivityTypeLabel(),
                    'description' => $this->activity_description ?? $this->description ?? null,
                    'duration_seconds' => $this->duration_seconds,
                    'duration_formatted' => $this->when($this->duration_seconds, $this->formatDuration($this->duration_seconds)),
                    'created_at' => $this->created_at,
                    'activity_context' => [
                        'category' => $this->getActivityCategory(),
                        'category_label' => $this->getActivityCategoryLabel(),
                        'is_academic' => $this->isAcademicActivity(),
                        'is_system' => $this->isSystemActivity(),
                    ],
                ];
            }),
        ];
    }
    
    /**
     * Get human-readable activity type label.
     *
     * @return string
     */
    private function getActivityTypeLabel()
    {
        $labels = [
            'login' => 'Login',
            'logout' => 'Logout',
            'exam_start' => 'Exam Started',
            'exam_submit' => 'Exam Submitted',
            'quiz_start' => 'Quiz Started',
            'quiz_submit' => 'Quiz Submitted',
            'profile_update' => 'Profile Updated',
            'scholarship_view' => 'Scholarship Viewed',
            'exam_view' => 'Exam Viewed',
            'question_view' => 'Question Viewed',
            'feedback_submit' => 'Feedback Submitted',
        ];
        
        return $labels[$this->activity_type] ?? 'Unknown Activity';
    }
    
    /**
     * Get activity category.
     *
     * @return string
     */
    private function getActivityCategory()
    {
        $categories = [
            'login' => 'authentication',
            'logout' => 'authentication',
            'exam_start' => 'academic',
            'exam_submit' => 'academic',
            'quiz_start' => 'academic',
            'quiz_submit' => 'academic',
            'profile_update' => 'user_management',
            'scholarship_view' => 'content',
            'exam_view' => 'content',
            'question_view' => 'content',
            'feedback_submit' => 'interaction',
        ];
        
        return $categories[$this->activity_type] ?? 'general';
    }
    
    /**
     * Get human-readable activity category label.
     *
     * @return string
     */
    private function getActivityCategoryLabel()
    {
        $labels = [
            'authentication' => 'Authentication',
            'academic' => 'Academic',
            'user_management' => 'User Management',
            'content' => 'Content',
            'interaction' => 'Interaction',
            'general' => 'General',
        ];
        
        $category = $this->getActivityCategory();
        return $labels[$category] ?? 'Unknown';
    }
    
    /**
     * Format duration in human readable format.
     *
     * @param  int  $seconds
     * @return string
     */
    private function formatDuration($seconds)
    {
        if (!$seconds) {
            return '0s';
        }

        if ($seconds < 60) {
            return round($seconds) . 's';
        } elseif ($seconds < 3600) {
            $minutes = floor($seconds / 60);
            $remainingSeconds = $seconds % 60;
            return $minutes . 'm ' . round($remainingSeconds) . 's';
        } else {
            $hours = floor($seconds / 3600);
            $minutes = floor(($seconds % 3600) / 60);
            return $hours . 'h ' . $minutes . 'm';
        }
    }
    
    /**
     * Check if the activity is recent (within last 24 hours).
     *
     * @return bool
     */
    private function isRecent()
    {
        return $this->created_at->diffInHours(now()) <= 24;
    }
    
    /**
     * Get session information.
     *
     * @return array
     */
    private function getSessionInfo()
    {
        return [
            'has_session_id' => !empty($this->session_id),
            'session_id' => $this->session_id,
            'ip_address' => $this->ip_address,
            'user_agent_truncated' => $this->user_agent ? substr($this->user_agent, 0, 100) : null,
        ];
    }
    
    /**
     * Get device information from user agent.
     *
     * @return array
     */
    private function getDeviceInfo()
    {
        if (!$this->user_agent) {
            return [
                'has_device_info' => false,
            ];
        }
        
        $userAgent = strtolower($this->user_agent);
        
        $device = [
            'has_device_info' => true,
            'is_mobile' => strpos($userAgent, 'mobile') !== false,
            'is_tablet' => strpos($userAgent, 'tablet') !== false,
            'is_desktop' => strpos($userAgent, 'mobile') === false && strpos($userAgent, 'tablet') === false,
        ];
        
        // Detect browser
        if (strpos($userAgent, 'chrome') !== false) {
            $device['browser'] = 'Chrome';
        } elseif (strpos($userAgent, 'firefox') !== false) {
            $device['browser'] = 'Firefox';
        } elseif (strpos($userAgent, 'safari') !== false) {
            $device['browser'] = 'Safari';
        } elseif (strpos($userAgent, 'edge') !== false) {
            $device['browser'] = 'Edge';
        } else {
            $device['browser'] = 'Unknown';
        }
        
        // Detect OS
        if (strpos($userAgent, 'windows') !== false) {
            $device['os'] = 'Windows';
        } elseif (strpos($userAgent, 'mac') !== false) {
            $device['os'] = 'macOS';
        } elseif (strpos($userAgent, 'linux') !== false) {
            $device['os'] = 'Linux';
        } elseif (strpos($userAgent, 'android') !== false) {
            $device['os'] = 'Android';
        } elseif (strpos($userAgent, 'ios') !== false) {
            $device['os'] = 'iOS';
        } else {
            $device['os'] = 'Unknown';
        }
        
        return $device;
    }
    
    /**
     * Check if the activity occurred during business hours.
     *
     * @return bool
     */
    private function isBusinessHours()
    {
        $hour = $this->created_at->format('H');
        $dayOfWeek = $this->created_at->dayOfWeek;
        
        // Business hours: Monday-Friday, 9 AM - 5 PM
        return $dayOfWeek >= 1 && $dayOfWeek <= 5 && $hour >= 9 && $hour <= 17;
    }
    
    /**
     * Check if the activity is academic related.
     *
     * @return bool
     */
    private function isAcademicActivity()
    {
        return in_array($this->activity_type, [
            'exam_start',
            'exam_submit',
            'quiz_start',
            'quiz_submit',
        ]);
    }
    
    /**
     * Check if the activity is system related.
     *
     * @return bool
     */
    private function isSystemActivity()
    {
        return in_array($this->activity_type, [
            'login',
            'logout',
        ]);
    }
}
