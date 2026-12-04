<?php

namespace App\Http\Controllers\Api\V1\Device;

use App\Http\Controllers\Api\V1\BaseController;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Registers the FCM token of the calling device against the signed-in user.
 *
 * Contract with the Android client (FcmTokenManager):
 * - the client sends {"fcm_token": "..."} (optionally + platform/app_version);
 * - the client keeps retrying until it receives HTTP 2xx, so this endpoint must
 *   stay idempotent and cheap;
 * - 422 is a client bug (missing token) and will NOT be retried into spam —
 *   the client only retries on transport failures.
 *
 * Tokens are never logged: they are push credentials, not diagnostics.
 */
class DeviceTokenController extends BaseController
{
    public function store(Request $request): JsonResponse
    {
        $validated = $this->validate($request, [
            'fcm_token' => ['required', 'string', 'max:4096'],
            'platform' => ['nullable', 'string', 'max:32'],
            'app_version' => ['nullable', 'string', 'max:32'],
        ]);

        $user = $request->user();
        $token = $validated['fcm_token'];

        if ($user->device_token !== $token) {
            $user->device_token = $token;
            $user->save();
        }

        return response()->json([
            'success' => true,
            'message' => 'Device token registered.',
            'data' => [
                'registered' => true,
            ],
        ]);
    }
}
