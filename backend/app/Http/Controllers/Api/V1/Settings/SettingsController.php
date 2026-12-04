<?php

namespace App\Http\Controllers\Api\V1\Settings;

use App\Http\Controllers\Api\V1\BaseController;
use App\Models\SystemSetting;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;

class SettingsController extends BaseController
{
    public function getSettings()
    {
        // Check if the table exists before querying
        if (!\Schema::hasTable('system_settings')) {
            \Log::warning('system_settings table does not exist — returning defaults');
            return $this->successResponse((object) []);
        }

        try {
            $settings = SystemSetting::all()->pluck('setting_value', 'setting_key');
            return $this->successResponse($settings);
        } catch (\Exception $e) {
            \Log::error('SettingsController::getSettings error: ' . $e->getMessage());
            return $this->serverErrorResponse('Failed to load settings');
        }
    }

    public function updateSettings(Request $request)
    {
        try {
            $settings = $request->all();

            // Ensure the table exists before writing
            if (!\Schema::hasTable('system_settings')) {
                return $this->errorResponse('system_settings table does not exist. Please run migrations.', 500);
            }

            foreach ($settings as $key => $value) {
                SystemSetting::updateOrCreate(
                    ['setting_key' => $key],
                    ['setting_value' => $value]
                );
            }

            return $this->successResponse(null, 'Settings updated successfully');
        } catch (\Exception $e) {
            \Log::error('SettingsController::updateSettings error: ' . $e->getMessage());
            return $this->serverErrorResponse('Failed to save settings: ' . (config('app.debug') ? $e->getMessage() : 'Server error'));
        }
    }
}
