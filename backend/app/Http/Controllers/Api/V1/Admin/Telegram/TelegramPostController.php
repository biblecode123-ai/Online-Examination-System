<?php

namespace App\Http\Controllers\Api\V1\Admin\Telegram;

use App\Http\Controllers\Controller;
use App\Jobs\SendTelegramDailyQuestionsJob;
use App\Models\TelegramDailyPost;
use App\Services\Telegram\DailyQuestionSelectionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/**
 * Admin monitoring for Workflow A (Daily Department Quiz): post history with
 * filters + server-side pagination, per-post detail, retry, and a server-side
 * "Generate Random Preview" backed by the real selection service.
 */
class TelegramPostController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $query = TelegramDailyPost::query()
            ->with('department:id,name')
            ->when($request->filled('department_id'), fn ($q) => $q->where('department_id', $request->integer('department_id')))
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->string('status')))
            ->when($request->filled('date'), fn ($q) => $q->whereDate('scheduled_for', $request->string('date')));

        $perPage = min(max((int) $request->input('per_page', 20), 1), 100);

        return response()->json([
            'data' => $query->latest('id')->paginate($perPage),
        ]);
    }

    public function show(TelegramDailyPost $post): JsonResponse
    {
        return response()->json([
            'data' => $post->load(['department:id,name', 'questions.question:id,question_text']),
        ]);
    }

    /**
     * Re-dispatch a failed post. Guarded so only genuinely failed posts can
     * be retried; a sent post can never be double-sent from the CMS.
     */
    public function retry(TelegramDailyPost $post): JsonResponse
    {
        if ($post->status === 'sent') {
            return response()->json(['message' => 'Post was already sent successfully.'], 422);
        }

        $post->update(['status' => 'pending', 'error_message' => null]);
        SendTelegramDailyQuestionsJob::dispatch($post);

        return response()->json(['message' => 'Retry queued', 'data' => $post->fresh()]);
    }

    /**
     * Generate Random Preview: performs the REAL selection (same service the
     * scheduled command uses) for a department without recording or sending.
     */
    public function preview(Request $request, DailyQuestionSelectionService $selectionService): JsonResponse
    {
        $validated = $request->validate([
            'department_id' => 'required|integer|exists:departments,id',
            'count' => 'nullable|integer|min:3|max:5',
        ]);

        $department = \App\Models\Department::query()->findOrFail($validated['department_id']);
        $count = $validated['count'] ?? ($department->telegramSetting->questions_per_day ?? 5);

        $questions = $selectionService->selectQuestions($department, (int) $count);

        return response()->json([
            'data' => [
                'department' => ['id' => $department->id, 'name' => $department->name],
                'question_count' => $questions->count(),
                'questions' => $questions->map(fn ($q) => [
                    'id' => $q->id,
                    'question_text' => $q->question_text,
                    'options' => $q->options->map(fn ($o) => ['id' => $o->id, 'option_text' => $o->option_text]),
                ]),
            ],
        ]);
    }

    /**
     * Send Test Quiz: builds a message from a REAL selection and dispatches
     * it to the department's configured group immediately.
     */
    public function sendTest(Request $request, DailyQuestionSelectionService $selectionService): JsonResponse
    {
        $validated = $request->validate([
            'department_id' => 'required|integer|exists:departments,id',
            'count' => 'nullable|integer|min:3|max:5',
        ]);

        $department = \App\Models\Department::query()->findOrFail($validated['department_id']);
        $setting = $department->telegramSetting;

        if (! $setting || ! $setting->chat_id) {
            return response()->json(['message' => 'Telegram is not configured for this department.'], 422);
        }

        $count = $validated['count'] ?? (int) ($setting->questions_per_day ?? 5);
        $questions = $selectionService->selectQuestions($department, $count);

        if ($questions->isEmpty()) {
            return response()->json(['message' => 'No eligible questions available for this department.'], 422);
        }

        $escape = fn ($value) => htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
        $labels = ['A', 'B', 'C', 'D', 'E', 'F'];

        $text = "📚 OFIJAN DAILY QUESTIONS (TEST)\n\n";
        $text .= "🎓 Department: {$escape($department->name)}\n";
        $text .= '📅 '.Carbon::now()->format('F j, Y')."\n\n";

        foreach ($questions->values() as $i => $question) {
            $text .= ($i + 1)."️⃣ ".$escape($question->question_text)."\n\n";
            foreach ($question->options->sortBy('id')->values() as $oi => $option) {
                $label = $labels[$oi] ?? '?';
                $text .= "{$label}. ".trim($escape($option->option_text))."\n";
            }
            $text .= "\n";
        }

        $text .= '🎓 Ofijan Exams';

        $telegram = app(\App\Services\Telegram\TelegramService::class);
        $result = $telegram->sendMessage($setting->chat_id, $text);

        return response()->json(['success' => (bool) ($result['success'] ?? false), 'error' => $result['error'] ?? null]);
    }
}
