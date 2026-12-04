<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\RejectSubscriptionPaymentRequest;
use App\Http\Resources\SubscriptionPaymentResource;
use App\Models\SubscriptionPayment;
use App\Services\SubscriptionPaymentService;
use Illuminate\Http\JsonResponse;

class AdminSubscriptionPaymentController extends Controller
{
    public function __construct(
        private SubscriptionPaymentService $paymentService
    ) {}

    /**
     * Get all pending payments for admin review.
     */
    public function index(): JsonResponse
    {
        $status = request()->query('status', 'pending');
        
        $query = SubscriptionPayment::with('user', 'plan', 'admin');

        if ($status) {
            $query->where('status', $status);
        }

        $payments = $query->latest()->paginate(20);

        return response()->json([
            'success' => true,
            'data' => SubscriptionPaymentResource::collection($payments),
            'meta' => [
                'current_page' => $payments->currentPage(),
                'per_page' => $payments->perPage(),
                'total' => $payments->total(),
                'last_page' => $payments->lastPage(),
            ],
        ]);
    }

    /**
     * Get single payment detail.
     */
    public function show(int $id): JsonResponse
    {
        $payment = SubscriptionPayment::with('user', 'plan', 'admin')->findOrFail($id);

        return response()->json([
            'success' => true,
            'data' => new SubscriptionPaymentResource($payment),
        ]);
    }

    /**
     * Approve a payment.
     */
    public function approve(int $id): JsonResponse
    {
        try {
            $payment = $this->paymentService->approvePayment($id, auth()->user());

            return response()->json([
                'success' => true,
                'message' => 'Payment approved successfully. Premium activated for user.',
                'data' => new SubscriptionPaymentResource($payment),
            ]);
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::error("AdminSubscriptionPaymentController approve error for ID {$id}: " . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 400);
        }
    }

    /**
     * Reject a payment.
     */
    public function reject(int $id, RejectSubscriptionPaymentRequest $request): JsonResponse
    {
        $reason = $request->validated('notes');
        $payment = $this->paymentService->rejectPayment($id, auth()->user(), $reason);

        return response()->json([
            'success' => true,
            'message' => 'Payment rejected successfully.',
            'data' => new SubscriptionPaymentResource($payment),
        ]);
    }
}
