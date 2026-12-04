<?php

namespace App\Http\Controllers\Api\V1\Telegram;

use App\Http\Controllers\Api\V1\BaseController;
use App\Services\TelegramService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class TelegramWebhookController extends BaseController
{
    protected $telegramService;

    public function __construct(TelegramService $telegramService)
    {
        $this->telegramService = $telegramService;
    }

    public function setWebhook(Request $request): JsonResponse
    {
        $secret = config('services.telegram.webhook_secret');

        if ($request->get('secret') !== $secret) {
            return $this->unauthorizedResponse('Invalid secret token.');
        }

        $url = config('app.url') . '/api/telegram/webhook';

        $response = $this->telegramService->setWebhook($url);

        return $this->successResponse([
            'status' => $response['ok'] ?? false,
        ], 'Requested webhook setup');
    }

    public function handleWebhook(Request $request): JsonResponse
    {
        $secret = config('services.telegram.webhook_secret');

        if ($request->header('X-Telegram-Bot-Api-Secret-Token') !== $secret) {
            Log::warning('Unauthorized Telegram Webhook attempt from IP: ' . $request->ip());
            return $this->unauthorizedResponse();
        }

        $update = $request->all();

        $this->telegramService->handleUpdate($update);

        return $this->successResponse(null, 'Webhook processed', 200);
    }
}
