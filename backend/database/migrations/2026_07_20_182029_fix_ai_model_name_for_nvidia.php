<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('system_settings')
            ->where('setting_key', 'ai_model')
            ->update(['setting_value' => 'nvidia/llama-3.3-nemotron-super-49b-v1.5']);
    }

    public function down(): void
    {
        DB::table('system_settings')
            ->where('setting_key', 'ai_model')
            ->update(['setting_value' => 'nvidia/llama-3.1-8b-instruct']);
    }
};
