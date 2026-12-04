<?php

namespace App\Http\Controllers\Api\V1\Admin\Telegram;

use App\Http\Controllers\Controller;
use App\Models\Department;
use App\Models\DepartmentTelegramSetting;
use App\Models\TelegramDailyPost;
use App\Models\TelegramDailyPostQuestion;
use App\Services\Telegram\TelegramService;
use App\Services\Telegram\DailyQuestionSelectionService;
use App\Jobs\SendTelegramDailyQuestionsJob;
use Illuminate\Http\Request;

class DepartmentTelegramController extends Controller
{
    public function index(Request $request)
    {
        $query = \App\Models\Department::with(['telegramSetting', 'examCategory']);

        if ($request->filled('exam_category_id') && $request->exam_category_id !== 'all') {
            $query->where('exam_category_id', $request->exam_category_id);
        }

        return $query->get()->map(function ($department) {
            $setting = $department->telegramSetting;
            return [
                'id' => $setting ? $setting->id : null,
                'department_id' => $department->id,
                'exam_category_id' => $department->exam_category_id,
                'department' => $department,
                'chat_id' => $setting ? $setting->chat_id : null,
                'questions_per_day' => $setting ? $setting->questions_per_day : 5,
                'send_time' => $setting ? $setting->send_time : null,
                'enabled' => $setting ? (bool) $setting->enabled : false,
                'daily_quiz_enabled' => $setting ? (bool) $setting->daily_quiz_enabled : false,
                'new_question_notifications_enabled' => $setting ? (bool) $setting->new_question_notifications_enabled : false,
            ];
        });
    }

    public function updateSettings(Request $request, \App\Models\Department $department)
    {
        $validated = $request->validate([
            'chat_id' => 'required|string',
            'enabled' => 'boolean',
            'daily_quiz_enabled' => 'boolean',
            'new_question_notifications_enabled' => 'boolean',
            'questions_per_day' => 'integer|min:1|max:50',
            'send_time' => 'nullable|date_format:H:i',
            'timezone' => 'string',
        ]);

        $setting = \App\Models\DepartmentTelegramSetting::updateOrCreate(
            ['department_id' => $department->id],
            $validated
        );

        return response()->json($setting);
    }

    public function testConnection(Department $department, TelegramService $telegramService)
    {
        $setting = $department->telegramSetting;
        if (!$setting || !$setting->chat_id) {
            return response()->json(['error' => 'Telegram not configured for this department'], 422);
        }

        $result = $telegramService->sendMessage($setting->chat_id, "Ofijan Telegram connection test successful.\n\nDepartment: {$department->name}");
        
        return response()->json($result);
    }

    public function sendNow(Department $department, DailyQuestionSelectionService $selectionService)
    {
        $setting = $department->telegramSetting;
        if (!$setting || !$setting->chat_id) {
            return response()->json(['error' => 'Telegram not configured for this department'], 422);
        }

        $questions = $selectionService->selectQuestions($department, $setting->questions_per_day);

        if ($questions->isEmpty()) {
            return response()->json(['error' => 'No eligible questions found'], 404);
        }

        $post = TelegramDailyPost::create([
            'department_id' => $department->id,
            'telegram_setting_id' => $setting->id,
            'chat_id' => $setting->chat_id,
            'scheduled_for' => now(),
            'status' => 'pending',
            'question_count' => $questions->count(),
        ]);

        foreach ($questions as $index => $question) {
            TelegramDailyPostQuestion::create([
                'telegram_daily_post_id' => $post->id,
                'question_id' => $question->id,
                'question_order' => $index + 1,
            ]);
        }

        SendTelegramDailyQuestionsJob::dispatch($post);

        return response()->json(['message' => 'Questions queued for sending', 'post_id' => $post->id]);
    }
}
