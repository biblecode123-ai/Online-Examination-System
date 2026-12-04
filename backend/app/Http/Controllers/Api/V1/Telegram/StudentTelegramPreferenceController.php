<?php

namespace App\Http\Controllers\Api\V1\Telegram;

use App\Http\Controllers\Api\V1\BaseController;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Student-facing Telegram notification preference (Workflow B).
 *
 * GET  /telegram/notification-preference — current connection + opt-in state
 * PATCH /telegram/notification-preference — update the opt-in flag
 *
 * The preference is stored server-side and enforced at send time; the
 * frontend toggle is presentation only.
 */
class StudentTelegramPreferenceController extends BaseController
{
    public function show(Request $request): JsonResponse
    {
        $user = $request->user();

        return $this->successResponse([
            'connected' => $user->hasLinkedTelegram(),
            'telegram_username' => $user->telegram_username,
            'new_question_opt_in' => (bool) $user->telegram_new_question_opt_in,
        ]);
    }

    public function update(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'new_question_opt_in' => 'required|boolean',
        ]);

        $request->user()->update([
            'telegram_new_question_opt_in' => $validated['new_question_opt_in'],
        ]);

        return $this->successResponse([
            'connected' => $request->user()->hasLinkedTelegram(),
            'telegram_username' => $request->user()->telegram_username,
            'new_question_opt_in' => (bool) $request->user()->telegram_new_question_opt_in,
        ], 'Notification preference updated');
    }
}
