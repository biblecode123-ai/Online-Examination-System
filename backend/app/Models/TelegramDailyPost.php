<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class TelegramDailyPost extends Model
{
    use HasFactory;

    protected $fillable = [
        'department_id',
        'telegram_setting_id',
        'chat_id',
        'scheduled_for',
        'scheduled_date',
        'sent_at',
        'status',
        'question_count',
        'telegram_message_id',
        'message_text',
        'error_message',
        'attempts',
    ];

    protected $casts = [
        'scheduled_for' => 'datetime',
        'sent_at' => 'datetime',
    ];

    public function department()
    {
        return $this->belongsTo(Department::class);
    }

    public function setting()
    {
        return $this->belongsTo(DepartmentTelegramSetting::class, 'telegram_setting_id');
    }

    public function questions()
    {
        return $this->hasMany(TelegramDailyPostQuestion::class, 'telegram_daily_post_id');
    }
}
