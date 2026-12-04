<?php

namespace App\Http\Controllers;

use App\Models\PaymentAccount;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class PaymentAccountController extends Controller
{
    /**
     * Get all active payment accounts (public).
     * GET /api/payment-accounts
     */
    public function index()
    {
        $accounts = PaymentAccount::active()->get();

        return response()->json(['accounts' => $accounts]);
    }

    /**
     * Get a specific payment account (public).
     * GET /api/payment-accounts/{id}
     */
    public function show($id)
    {
        $account = PaymentAccount::active()->findOrFail($id);

        return response()->json(['account' => $account]);
    }

    /**
     * Create a new payment account (admin only).
     * POST /api/admin/payment-accounts
     */
    public function store(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'name' => 'required|string|max:255',
            'account_number' => 'required|string|max:255',
            'bank_name' => 'required|string|max:255',
            'account_type' => 'required|string|max:50',
            'qr_code' => 'nullable|string|max:500',
            'instructions' => 'nullable|string',
            'is_active' => 'boolean',
            'sort_order' => 'integer',
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }

        $account = PaymentAccount::create([
            'name' => $request->name,
            'account_number' => $request->account_number,
            'bank_name' => $request->bank_name,
            'account_type' => $request->account_type,
            'qr_code' => $request->qr_code,
            'instructions' => $request->instructions,
            'is_active' => $request->is_active ?? true,
            'sort_order' => $request->sort_order ?? 0,
        ]);

        return response()->json([
            'message' => 'Payment account created successfully',
            'account' => $account,
        ], 201);
    }

    /**
     * Update a payment account (admin only).
     * PUT /api/admin/payment-accounts/{id}
     */
    public function update(Request $request, $id)
    {
        $account = PaymentAccount::findOrFail($id);

        $validator = Validator::make($request->all(), [
            'name' => 'string|max:255',
            'account_number' => 'string|max:255',
            'bank_name' => 'string|max:255',
            'account_type' => 'string|max:50',
            'qr_code' => 'nullable|string|max:500',
            'instructions' => 'nullable|string',
            'is_active' => 'boolean',
            'sort_order' => 'integer',
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }

        $account->update($request->only([
            'name',
            'account_number',
            'bank_name',
            'account_type',
            'qr_code',
            'instructions',
            'is_active',
            'sort_order',
        ]));

        return response()->json([
            'message' => 'Payment account updated successfully',
            'account' => $account->fresh(),
        ]);
    }

    /**
     * Delete a payment account (admin only).
     * DELETE /api/admin/payment-accounts/{id}
     */
    public function destroy($id)
    {
        $account = PaymentAccount::findOrFail($id);
        $account->delete();

        return response()->json([
            'message' => 'Payment account deleted successfully',
        ]);
    }

    /**
     * Get all payment accounts including inactive (admin only).
     * GET /api/admin/payment-accounts
     */
    public function adminIndex()
    {
        $accounts = PaymentAccount::withTrashed()
            ->orderBy('sort_order', 'asc')
            ->orderBy('created_at', 'desc')
            ->get();

        return response()->json(['accounts' => $accounts]);
    }
}
