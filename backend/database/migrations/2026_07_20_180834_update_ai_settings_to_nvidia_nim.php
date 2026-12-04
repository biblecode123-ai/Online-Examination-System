<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $settings = [
            'ai_api_key' => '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',
            'ai_base_url' => 'https://integrate.api.nvidia.com/v1',
            'ai_model' => 'nvidia/llama-3.1-8b-instruct',
            'ai_api_keys' => json_encode(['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']),
        ];

        foreach ($settings as $key => $value) {
            DB::table('system_settings')->updateOrInsert(
                ['setting_key' => $key],
                ['setting_value' => $value, 'created_at' => now(), 'updated_at' => now()]
            );
        }
    }

    public function down(): void
    {
        DB::table('system_settings')->whereIn('setting_key', [
            'ai_api_key', 'ai_base_url', 'ai_model', 'ai_api_keys',
        ])->delete();
    }
};
