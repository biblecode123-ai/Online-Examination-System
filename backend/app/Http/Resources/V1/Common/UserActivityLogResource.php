<?php

namespace App\Http\Resources\V1\Common;

use Illuminate\Http\Resources\Json\JsonResource;

class UserActivityLogResource extends JsonResource
{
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

            'student' => $this->whenLoaded('student', function () {
                return [
                    'id' => $this->student->id,
                    'name' => $this->student->name,
                    'email' => $this->student->email,
                    'role' => $this->student->role,
                    'telegram_username' => $this->student->telegram_username,
                ];
            }),

            'activity_type_label' => $this->getActivityTypeLabel(),
            'duration_formatted' => $this->when($this->duration_seconds, $this->formatDuration($this->duration_seconds)),
            'has_duration' => !empty($this->duration_seconds),
            'has_metadata' => !empty($this->metadata),
            'is_recent' => $this->isRecent(),
            'activity_category' => $this->getActivityCategory(),
            'session_info' => $this->getSessionInfo(),
            'device_info' => $this->getDeviceInfo(),
        ];
    }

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

    private function isRecent()
    {
        return $this->created_at->diffInHours(now()) <= 24;
    }

    private function getSessionInfo()
    {
        return [
            'has_session_id' => !empty($this->session_id),
            'session_id' => $this->session_id,
            'ip_address' => $this->ip_address,
            'user_agent_truncated' => $this->user_agent ? substr($this->user_agent, 0, 100) : null,
        ];
    }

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
}
