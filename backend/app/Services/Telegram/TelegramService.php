<?php

namespace App\Services\Telegram;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class TelegramService
{
    protected string $botToken;
    protected string $baseUrl;

    public function __construct()
    {
        $this->botToken = config('services.telegram.bot_token');
        $this->baseUrl = config('services.telegram.api_base_url');
    }

    public function sendMessage(string $chatId, string $text, array $options = [])
    {
        $url = "{$this->baseUrl}/bot{$this->botToken}/sendMessage";
        
        $payload = array_merge([
            'chat_id' => $chatId,
            'text' => $text,
            'parse_mode' => 'HTML',
            'disable_web_page_preview' => true,
        ], $options);

        try {
            $response = Http::post($url, $payload);
            
            if ($response->successful()) {
                return [
                    'success' => true,
                    'message_id' => $response->json('result.message_id'),
                    'response' => $response->json(),
                ];
            }
            
            Log::error('Telegram sendMessage failed', [
                'chat_id' => $chatId,
                'response' => $response->body(),
                'status' => $response->status(),
            ]);

            return [
                'success' => false,
                'error' => $response->json('description') ?? 'Unknown Telegram error',
            ];
        } catch (\Exception $e) {
            Log::error('Telegram sendMessage exception', [
                'chat_id' => $chatId,
                'message' => $e->getMessage(),
            ]);
            return [
                'success' => false,
                'error' => $e->getMessage(),
            ];
        }
    }

    public function getMe()
    {
        $url = "{$this->baseUrl}/bot{$this->botToken}/getMe";
        try {
            $response = Http::get($url);
            if ($response->successful()) {
                return [
                    'success' => true,
                    'response' => $response->json(),
                ];
            }
            return [
                'success' => false,
                'error' => $response->json('description') ?? 'Unknown error',
            ];
        } catch (\Exception $e) {
            return [
                'success' => false,
                'error' => $e->getMessage(),
            ];
        }
    }

    public function getChat(string $chatId)
    {
        $url = "{$this->baseUrl}/bot{$this->botToken}/getChat";
        try {
            $response = Http::post($url, ['chat_id' => $chatId]);
            if ($response->successful()) {
                return [
                    'success' => true,
                    'response' => $response->json(),
                ];
            }
            return [
                'success' => false,
                'error' => $response->json('description') ?? 'Unknown error',
            ];
        } catch (\Exception $e) {
            return [
                'success' => false,
                'error' => $e->getMessage(),
            ];
        }
    }
}
