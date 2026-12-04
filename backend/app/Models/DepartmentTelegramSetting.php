<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class DepartmentTelegramSetting extends Model
{
    use HasFactory;

    protected $fillable = [
        'department_id',
        'chat_id',
        'chat_type',
        'title',
        'username',
        'enabled',
        'daily_quiz_enabled',
        'new_question_notifications_enabled',
        'questions_per_day',
        'send_time',
        'timezone',
        'selection_mode',
        'difficulty_mode',
        'answer_reveal_mode',
        'last_successful_sent_at',
    ];

    protected $casts = [
        'enabled' => 'boolean',
        'daily_quiz_enabled' => 'boolean',
        'new_question_notifications_enabled' => 'boolean',
    ];

    public function department()
    {
        return $this->belongsTo(Department::class);
    }

    public function posts()
    {
        return $this->hasMany(TelegramDailyPost::class, 'telegram_setting_id');
    }
}
