<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\PaymentAccountResource;
use App\Models\PaymentAccount;
use Illuminate\Http\JsonResponse;

class PaymentAccountController extends Controller
{
    /**
     * Get all active payment accounts.
     */
    public function index(): JsonResponse
    {
        $accounts = PaymentAccount::where('is_active', true)
            ->orderBy('sort_order')
            ->get();

        return response()->json([
            'success' => true,
            'data' => PaymentAccountResource::collection($accounts),
        ]);
    }
}
