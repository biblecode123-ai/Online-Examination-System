<?php

namespace App\Http\Controllers\Api\V1\Admin\Telegram;

use App\Http\Controllers\Controller;
use App\Jobs\SendNewQuestionNotificationJob;
use App\Models\TelegramQuestionDelivery;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Admin monitoring for Workflow B (new-question notifications): history with
 * filters + server-side pagination, and a guarded retry for failed rows.
 */
class TelegramNotificationController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $query = TelegramQuestionDelivery::query()
            ->with([
                'question:id,question_text',
                'user:id,name,email',
                'department:id,name',
            ])
            ->when($request->filled('department_id'), fn ($q) => $q->where('department_id', $request->integer('department_id')))
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->string('status')))
            ->when($request->filled('question_id'), fn ($q) => $q->where('question_id', $request->integer('question_id')))
            ->when($request->filled('date'), fn ($q) => $q->whereDate('created_at', $request->string('date')));

        $perPage = min(max((int) $request->input('per_page', 20), 1), 100);

        return response()->json([
            'data' => $query->latest('id')->paginate($perPage),
        ]);
    }

    /**
     * Retry a failed delivery. Idempotent by construction: the ledger row
     * exists, so a retry can never produce a second notification for the
     * same (question, user) pair.
     */
    public function retry(TelegramQuestionDelivery $delivery): JsonResponse
    {
        if (! in_array($delivery->status, ['failed', 'skipped'], true)) {
            return response()->json([
                'message' => "Only failed or skipped deliveries can be retried (current: {$delivery->status}).",
            ], 422);
        }

        $delivery->update(['status' => 'pending', 'error_message' => null]);
        SendNewQuestionNotificationJob::dispatch($delivery);

        return response()->json(['message' => 'Retry queued', 'data' => $delivery->fresh()]);
    }
}
