<?php

namespace App\Http\Controllers\Api\V1\Academic;

use App\Http\Controllers\Controller;
use App\Services\AcademicOrganizationService as S;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AcademicSettingsController extends Controller
{
    public function show(): JsonResponse
    {
        return response()->json([
            'enabled' => S::isEnabled(),
            'calendar_year_requirement' => S::calendarYearRequirement(),
            'sections_enabled' => S::sectionsEnabled(),
            'enrollment_required' => S::enrollmentRequired(),
            'multiple_enrollments' => S::multipleEnrollmentsAllowed(),
            'transfers_enabled' => S::transfersEnabled(),
            'promotions_enabled' => S::promotionsEnabled(),
            'models' => json_decode(\App\Models\SystemSetting::get(S::SETTING_MODELS, '[]'), true) ?: [],
        ]);
    }

    public function update(Request $request): JsonResponse
    {
        $data = $request->validate([
            'enabled' => 'sometimes|boolean',
            'calendar_year_requirement' => 'sometimes|in:required,optional,not_applicable',
            'sections_enabled' => 'sometimes|boolean',
            'enrollment_required' => 'sometimes|boolean',
            'multiple_enrollments' => 'sometimes|boolean',
            'transfers_enabled' => 'sometimes|boolean',
            'promotions_enabled' => 'sometimes|boolean',
            'models' => 'sometimes|array',
        ]);

        $map = [
            'enabled' => S::SETTING_ENABLED,
            'sections_enabled' => S::SETTING_SECTIONS_ENABLED,
            'enrollment_required' => S::SETTING_ENROLLMENT_REQUIRED,
            'multiple_enrollments' => S::SETTING_MULTIPLE_ENROLLMENTS,
            'transfers_enabled' => S::SETTING_TRANSFERS_ENABLED,
            'promotions_enabled' => S::SETTING_PROMOTIONS_ENABLED,
        ];

        foreach ($map as $input => $key) {
            if (array_key_exists($input, $data)) {
                \App\Models\SystemSetting::set($key, $data[$input] ? '1' : '0');
            }
        }
        if (array_key_exists('calendar_year_requirement', $data)) {
            \App\Models\SystemSetting::set(S::SETTING_CALENDAR_YEAR, $data['calendar_year_requirement']);
        }
        if (array_key_exists('models', $data)) {
            \App\Models\SystemSetting::set(S::SETTING_MODELS, json_encode($data['models']));
        }

        return $this->show();
    }
}
