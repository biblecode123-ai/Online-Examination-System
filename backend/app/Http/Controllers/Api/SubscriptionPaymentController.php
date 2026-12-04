<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreSubscriptionPaymentRequest;
use App\Http\Resources\SubscriptionPaymentResource;
use App\Models\SubscriptionPayment;
use App\Services\PremiumEligibilityService;
use App\Services\SubscriptionPaymentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class SubscriptionPaymentController extends Controller
{
    public function __construct(
        private SubscriptionPaymentService $paymentService
    ) {}

    /**
     * Submit a payment proof.
     */
    public function store(StoreSubscriptionPaymentRequest $request): JsonResponse
    {
        $data = $request->validated();

        // Department Premium eligibility (same rule as the V1 + legacy
        // payment endpoints): reject before anything touches disk.
        $denial = PremiumEligibilityService::denial(auth()->user());
        if ($denial !== null) {
            return response()->json($denial, 422);
        }

        // Handle screenshot upload
        $path = '';
        if ($request->hasFile('screenshot')) {
            $path = $request->file('screenshot')->store('payment-proofs', 'public');
            $data['screenshot'] = $path;
        }

        // Route through the shared, race-safe submission flow (reuse-or-create
        // under a row lock + partial unique index) instead of a blind insert so
        // this surface can never create duplicate open requests either.
        $payment = $this->paymentService->submitPaymentProof(auth()->user(), $data, $path);

        return response()->json([
            'success' => true,
            'message' => 'Payment proof submitted successfully. Waiting for admin approval.',
            'data' => new SubscriptionPaymentResource($payment->load('plan')),
        ], 201);
    }

    /**
     * Get authenticated user's payment history.
     */
    public function myPayments(Request $request): JsonResponse
    {
        $perPage = $request->get('per_page', 15);
        $payments = $this->paymentService->getUserPaymentHistory(auth()->user(), $perPage);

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
}
