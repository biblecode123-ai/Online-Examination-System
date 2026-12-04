<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class TelegramDailyPostQuestion extends Model
{
    use HasFactory;

    protected $fillable = [
        'telegram_daily_post_id',
        'question_id',
        'question_order',
    ];

    public function post()
    {
        return $this->belongsTo(TelegramDailyPost::class, 'telegram_daily_post_id');
    }

    public function question()
    {
        return $this->belongsTo(Question::class);
    }
}
