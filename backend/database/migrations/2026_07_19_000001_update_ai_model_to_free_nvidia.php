<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('system_settings')->where('setting_key', 'ai_model')->update([
            'setting_value' => 'nvidia/nemotron-3-super-120b-a12b:free',
        ]);
    }

    public function down(): void
    {
        DB::table('system_settings')->where('setting_key', 'ai_model')->update([
            'setting_value' => 'nvidia/nemotron-3-super-120b-a12b:free',
        ]);
    }
};
