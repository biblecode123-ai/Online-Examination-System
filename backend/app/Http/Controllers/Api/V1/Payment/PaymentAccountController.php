<?php

namespace App\Http\Controllers\Api\V1\Payment;

use App\Http\Controllers\Api\V1\BaseController;
use App\Models\PaymentAccount;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class PaymentAccountController extends BaseController
{
    public function index()
    {
        $accounts = PaymentAccount::active()->get();

        return $this->successResponse($accounts);
    }

    public function show($id)
    {
        $account = PaymentAccount::active()->findOrFail($id);

        return $this->successResponse($account);
    }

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
            return $this->validationErrorResponse($validator->errors()->toArray());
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

        return $this->createdResponse($account, 'Payment account created successfully');
    }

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
            return $this->validationErrorResponse($validator->errors()->toArray());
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

        return $this->successResponse($account->fresh(), 'Payment account updated successfully');
    }

    public function destroy($id)
    {
        $account = PaymentAccount::findOrFail($id);
        $account->delete();

        return $this->noContentResponse('Payment account deleted successfully');
    }

    public function adminIndex()
    {
        $accounts = PaymentAccount::withTrashed()
            ->orderBy('sort_order', 'asc')
            ->orderBy('created_at', 'desc')
            ->get();

        return $this->successResponse($accounts);
    }
}
