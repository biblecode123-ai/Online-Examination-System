<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\StudyTelegramNotificationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class StudyTelegramController extends Controller
{
    public function __construct(
        protected StudyTelegramNotificationService $notificationService
    ) {}

    /**
     * Send a daily summary to the authenticated user's Telegram.
     */
    public function dailySummary(): JsonResponse
    {
        $sent = $this->notificationService->sendDailySummary(auth()->id());

        return response()->json([
            'success' => $sent,
            'message' => $sent ? 'Daily summary sent to Telegram' : 'Telegram not linked or send failed',
        ]);
    }

    /**
     * Manually trigger all pending reminders (admin/cron).
     */
    public function triggerReminders(): JsonResponse
    {
        $sent = $this->notificationService->sendPendingReminders();

        return response()->json([
            'success' => true,
            'message' => "{$sent} reminder(s) sent",
        ]);
    }
}
