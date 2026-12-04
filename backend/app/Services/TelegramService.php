<?php

namespace App\Services;

use App\Models\User;
use App\Models\Exam;
use App\Models\ExamAttempt;
use App\Models\ExamQuestion;
use App\Models\StudentAnswer;
use App\Services\ExamSubmissionService;
use App\Jobs\ProcessTelegramPDF;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;

class TelegramService
{
    protected $token;
    protected $baseUrl;

    public function __construct()
    {
        // SECURITY: the bot token lives ONLY in backend env config
        // (config/services.php <- TELEGRAM_BOT_TOKEN). Never in the database,
        // CMS, frontend, logs or API responses.
        $this->token = config('services.telegram.bot_token');
        $this->baseUrl = "https://api.telegram.org/bot{$this->token}";
    }

    /**
     * Set the Webhook URL for Telegram to post updates to.
     *
     * @param string $url
     * @return array|bool
     */
    public function setWebhook($url)
    {
        if (empty($this->token)) {
            Log::error('Telegram Bot Token is missing. Please configure it in .env');
            return false;
        }

        try {
            $secret = config('services.telegram.webhook_secret');
            
            $response = Http::get("{$this->baseUrl}/setWebhook", [
                'url' => $url,
                'secret_token' => $secret
            ]);

            return $response->json();
        } catch (\Exception $e) {
            Log::error('Telegram Service Exception: ' . $e->getMessage());
            return false;
        }
    }

    /**
     * Send a text message to a specific chat ID.
     *
     * @param string $chatId
     * @param string $text
     * @param array $options
     * @return bool
     */
    public function sendMessage($chatId, $text, $options = [])
    {
        if (empty($this->token)) {
            Log::error('Telegram Bot Token is missing. Please configure it in .env');
            return false;
        }

        try {
            $response = Http::post("{$this->baseUrl}/sendMessage", array_merge([
                'chat_id' => $chatId,
                'text' => $text,
                'parse_mode' => 'HTML',
                'disable_web_page_preview' => false,
            ], $options));

            if ($response->successful()) {
                return true;
            }

            Log::error('Telegram API error: ' . $response->body());
            return false;
        } catch (\Exception $e) {
            Log::error('Telegram Service Exception: ' . $e->getMessage());
            return false;
        }
    }

    /**
     * Send a document (file) to a specific chat ID.
     *
     * @param string $chatId
     * @param string $filePath Absolute path to the file
     * @param string $caption
     * @return bool
     */
    public function sendDocument($chatId, $filePath, $caption = "")
    {
        if (empty($this->token) || !file_exists($filePath)) {
            Log::error('Telegram Token missing or file not found: ' . $filePath);
            return false;
        }

        try {
            $response = Http::attach(
                'document', file_get_contents($filePath), basename($filePath)
            )->post("{$this->baseUrl}/sendDocument", [
                'chat_id' => $chatId,
                'caption' => $caption,
                'parse_mode' => 'HTML',
            ]);

            if ($response->successful()) {
                return true;
            }

            Log::error('Telegram API error (sendDocument): ' . $response->body());
            return false;
        } catch (\Exception $e) {
            Log::error('Telegram Service Exception (sendDocument): ' . $e->getMessage());
            return false;
        }
    }

    /**
     * Notify all administrators via Telegram.
     */
    public function notifyAdmins($message)
    {
        // Queued: Telegram HTTP calls blocked API responses when run inline.
        // Fire-and-forget by contract (no caller uses a return value), so every
        // admin alert goes through the queue with retries.
        $chatIds = User::where('role', 'admin')
            ->whereNotNull('telegram_chat_id')
            ->pluck('telegram_chat_id');

        foreach ($chatIds as $chatId) {
            \App\Jobs\SendTelegramMessageJob::dispatch(
                $chatId,
                "🔔 <b>Admin Alert</b>\n\n{$message}"
            );
        }
    }

    /**
     * Handle incoming update from Telegram.
     */
    public function handleUpdate(array $update)
    {
        if (isset($update['message'])) {
            $message = $update['message'];
            $chatId = $message['chat']['id'];
            $from = $message['from'];

            if (isset($message['photo'])) {
                return $this->handlePhoto($chatId, $message['photo']);
            }

            $text = $message['text'] ?? '';
            return $this->processCommand($chatId, $text, $from);
        }

        if (isset($update['callback_query'])) {
            $callback = $update['callback_query'];
            $chatId = $callback['message']['chat']['id'];
            $data = $callback['data'];
            $messageId = $callback['message']['message_id'];

            return $this->processCallback($chatId, $data, $messageId);
        }

        return true;
    }

    /**
     * Process text commands and messages.
     */
    protected function processCommand($chatId, $text, $from)
    {
        $user = User::where('telegram_chat_id', $chatId)->orWhere('telegram_user_id', $from['id'])->first();

        // 1. Check for linking code (6 digits)
        if (preg_match('/^\d{6}$/', $text)) {
            return $this->handleLinkingCode($chatId, $text, $from);
        }

        if ($text === '/start') {
            if ($user) {
                return $this->sendMessage($chatId, "👋 <b>Welcome back, {$user->name}!</b>\n\nUse /exams to browse available tests or send photos to generate a PDF.");
            } else {
                return $this->sendMessage($chatId, "🚀 <b>Welcome to Ofijan Bot!</b>\n\nPlease link your account to get started.\n\n1. Login to Ofijan website\n2. Go to Profile Settings\n3. Generate a <b>Telegram Link Code</b>\n4. Send that 6-digit code here.");
            }
        }

        if (!$user) {
            return $this->sendMessage($chatId, "⚠️ Please link your account first by sending your 6-digit code.");
        }

        if ($text === '/exams') {
            return $this->sendExamList($chatId);
        }

        if ($text === '/pdf') {
            Cache::put("tg_state:{$chatId}", ['mode' => 'pdf_uploading', 'images' => []], now()->addMinutes(30));
            return $this->sendMessage($chatId, "📸 <b>PDF Mode Activated</b>\n\nPlease send the photos you want to include in the PDF. When finished, click the <b>'✅ Generate PDF'</b> button that will appear.");
        }

        if ($text === '/cancel') {
            Cache::forget("tg_state:{$chatId}");
            return $this->sendMessage($chatId, "❌ Current operation cancelled.");
        }

        // Handle active states
        $state = Cache::get("tg_state:{$chatId}");
        if ($state && $state['mode'] === 'pdf_uploading' && $text === '✅ Generate PDF') {
            return $this->finalizePDF($chatId);
        }

        return $this->sendMessage($chatId, "❓ Unknown command. Use /exams to see tests or /pdf to generate documents.");
    }

    /**
     * Process callback queries from inline buttons.
     */
    protected function processCallback($chatId, $data, $messageId)
    {
        if (str_starts_with($data, 'exam_info:')) {
            $examId = str_replace('exam_info:', '', $data);
            return $this->sendExamInfo($chatId, $examId, $messageId);
        }

        if (str_starts_with($data, 'exam_start:')) {
            $examId = str_replace('exam_start:', '', $data);
            return $this->startExam($chatId, $examId);
        }

        if (str_starts_with($data, 'ans:')) {
            // Format: ans:{attemptId}:{questionId}:{optionId}
            $parts = explode(':', $data);
            return $this->handleAnswer($chatId, $parts[1], $parts[2], $parts[3]);
        }

        if (str_starts_with($data, 'exam_submit:')) {
            $attemptId = str_replace('exam_submit:', '', $data);
            return $this->submitExam($chatId, $attemptId);
        }

        return true;
    }

    /**
     * Handle account linking logic.
     */
    protected function handleLinkingCode($chatId, $code, $from)
    {
        $user = User::where('telegram_link_code', $code)
            ->where('telegram_link_expires_at', '>', now())
            ->first();

        if (!$user) {
            return $this->sendMessage($chatId, "❌ Invalid or expired code. Please generate a new one from the website.");
        }

        $user->update([
            'telegram_user_id' => $from['id'],
            'telegram_chat_id' => $chatId,
            'telegram_link_code' => null,
            'telegram_link_expires_at' => null,
        ]);

        return $this->sendMessage($chatId, "✅ <b>Success!</b>\n\nYour account <b>{$user->email}</b> is now linked. You can now use /exams to start testing.");
    }

    /**
     * Send list of available exams.
     */
    public function sendExamList($chatId)
    {
        $exams = Exam::where('is_active', true)->latest()->limit(10)->get();

        if ($exams->isEmpty()) {
            return $this->sendMessage($chatId, "📭 No exams available at the moment.");
        }

        $buttons = [];
        foreach ($exams as $exam) {
            $buttons[] = [['text' => $exam->exam_title, 'callback_data' => "exam_info:{$exam->id}"]];
        }

        return $this->sendMessage($chatId, "📚 <b>Select an Exam:</b>", [
            'reply_markup' => json_encode(['inline_keyboard' => $buttons])
        ]);
    }

    /**
     * Show info about a specific exam.
     */
    protected function sendExamInfo($chatId, $examId, $messageId)
    {
        $exam = Exam::with('category')->find($examId);
        if (!$exam) return false;

        $text = "📝 <b>{$exam->exam_title}</b>\n\n";
        $text .= "📂 Category: " . ($exam->category->name ?? 'N/A') . "\n";
        $text .= "⏱ Time: {$exam->total_time} mins\n";
        $text .= "❓ Questions: " . $exam->questions()->count() . "\n\n";
        $text .= "Ready to start?";

        $buttons = [
            [
                ['text' => '🚀 Start Exam', 'callback_data' => "exam_start:{$examId}"],
                ['text' => '⬅️ Back', 'callback_data' => 'exam_list']
            ]
        ];

        // Edit original message
        return Http::post("{$this->baseUrl}/editMessageText", [
            'chat_id' => $chatId,
            'message_id' => $messageId,
            'text' => $text,
            'parse_mode' => 'HTML',
            'reply_markup' => json_encode(['inline_keyboard' => $buttons])
        ]);
    }

    /**
     * Start an exam session.
     */
    public function startExam($chatId, $examId)
    {
        $user = User::where('telegram_chat_id', $chatId)->first();
        $exam = Exam::find($examId);

        if (!$user || !$exam) return false;

        // Check for existing ongoing attempt
        $attempt = ExamAttempt::where('user_id', $user->id)
            ->where('exam_id', $examId)
            ->whereIn('status', ['started', 'in_progress'])
            ->first();

        if (!$attempt) {
            $questionCount = ExamQuestion::where('exam_id', $exam->id)->count();
            $attempt = ExamAttempt::create([
                'user_id' => $user->id,
                'exam_id' => $examId,
                'start_time' => now(),
                'status' => 'started',
                'total_questions' => $questionCount,
            ]);
        }

        Cache::put("tg_exam:{$chatId}", [
            'attempt_id' => $attempt->id,
            'current_index' => 0
        ], now()->addHours(2));

        return $this->sendQuestion($chatId, $attempt->id, 0);
    }

    /**
     * Send a specific question from an attempt.
     */
    public function sendQuestion($chatId, $attemptId, $index)
    {
        $attempt = ExamAttempt::with('exam')->find($attemptId);
        $questions = ExamQuestion::where('exam_id', $attempt->exam_id)
            ->with(['question', 'question.options'])
            ->get();

        if ($index >= $questions->count()) {
            return $this->sendMessage($chatId, "🏁 You've reached the end of the exam. Click below to submit your results.", [
                'reply_markup' => json_encode([
                    'inline_keyboard' => [[['text' => '📤 Submit Exam', 'callback_data' => "exam_submit:{$attemptId}"]]]
                ])
            ]);
        }

        $eq = $questions[$index];
        $q = $eq->question;

        $text = "<b>Question " . ($index + 1) . "/{$questions->count()}</b>\n\n";
        $text .= $q->question_text;

        $buttons = [];
        foreach ($q->options as $option) {
            $buttons[] = [['text' => $option->option_text, 'callback_data' => "ans:{$attemptId}:{$q->id}:{$option->id}"]];
        }

        // Add skip or navigation if needed
        $buttons[] = [['text' => '➡️ Next Question', 'callback_data' => "ans:{$attemptId}:{$q->id}:skip"]];

        return $this->sendMessage($chatId, $text, [
            'reply_markup' => json_encode(['inline_keyboard' => $buttons])
        ]);
    }

    /**
     * Handle user's answer to a question.
     */
    protected function handleAnswer($chatId, $attemptId, $questionId, $optionId)
    {
        if ($optionId !== 'skip') {
            StudentAnswer::updateOrCreate(
                ['attempt_id' => $attemptId, 'question_id' => $questionId],
                ['selected_option_id' => $optionId, 'answered_at' => now()]
            );
        }

        $state = Cache::get("tg_exam:{$chatId}");
        $nextIndex = $state['current_index'] + 1;
        
        Cache::put("tg_exam:{$chatId}", [
            'attempt_id' => $attemptId,
            'current_index' => $nextIndex
        ], now()->addHours(2));

        return $this->sendQuestion($chatId, $attemptId, $nextIndex);
    }

    /**
     * Submit the final exam results.
     */
    public function submitExam($chatId, $attemptId)
    {
        $attempt = ExamAttempt::find($attemptId);
        if (!$attempt || $attempt->status === 'completed') return false;

        $answers = StudentAnswer::where('attempt_id', $attemptId)->get()->map(function($a) {
            return [
                'question_id' => $a->question_id,
                'selected_option_id' => $a->selected_option_id,
            ];
        })->toArray();

        $submissionService = new ExamSubmissionService();
        $result = $submissionService->processSubmission($attempt, $answers);

        Cache::forget("tg_exam:{$chatId}");

        $text = "🎊 <b>Exam Completed!</b>\n\n";
        $text .= "📊 Score: <b>{$result['score']}%</b>\n";
        $text .= "✅ Correct: {$result['correct_answers']}\n";
        $text .= "❌ Wrong: {$result['wrong_answers']}\n";
        $text .= "⏭ Skipped: {$result['skipped_answers']}\n\n";
        $text .= "Great job! Use /exams to try another one.";

        return $this->sendMessage($chatId, $text);
    }

    /**
     * Handle photo uploads for PDF mode.
     */
    protected function handlePhoto($chatId, $photos)
    {
        $state = Cache::get("tg_state:{$chatId}");
        
        if (!$state || $state['mode'] !== 'pdf_uploading') {
            return $this->sendMessage($chatId, "📸 I noticed you sent a photo. Use /pdf to start the document generation mode!");
        }

        // Get the largest photo size
        $photo = end($photos);
        $fileId = $photo['file_id'];
        
        $response = Http::get("{$this->baseUrl}/getFile", ['file_id' => $fileId]);
        $filePath = $response->json()['result']['file_path'];
        $fileUrl = "https://api.telegram.org/file/bot{$this->token}/{$filePath}";

        $state['images'][] = $fileUrl;
        Cache::put("tg_state:{$chatId}", $state, now()->addMinutes(30));

        $count = count($state['images']);
        return $this->sendMessage($chatId, "📸 Received photo #{$count}.\n\nContinue sending photos or click below to finish.", [
            'reply_markup' => json_encode([
                'keyboard' => [[['text' => '✅ Generate PDF']]],
                'resize_keyboard' => true,
                'one_time_keyboard' => true
            ])
        ]);
    }

    /**
     * Finalize PDF and dispatch job.
     */
    protected function finalizePDF($chatId)
    {
        $state = Cache::get("tg_state:{$chatId}");
        if (!$state || empty($state['images'])) {
            return $this->sendMessage($chatId, "⚠️ No images received. Operation cancelled.");
        }

        $images = $state['images'];
        $count = count($images);
        $mode = ($count === 2) ? 'clean' : 'structured';

        Cache::forget("tg_state:{$chatId}");

        // Dispatch background job
        ProcessTelegramPDF::dispatch($chatId, $images, $mode);

        return $this->sendMessage($chatId, "⚙️ <b>Processing your PDF...</b>\n\nI'm generating a {$mode} layout PDF with {$count} images. I'll send it to you shortly!", [
            'reply_markup' => json_encode(['remove_keyboard' => true])
        ]);
    }
}
