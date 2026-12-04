<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ai_import_settings', function (Blueprint $table) {
            $table->id();
            $table->string('key')->unique();
            $table->longText('value')->nullable();
            $table->string('type')->default('string');
            $table->timestamps();
        });

        $defaults = [
            'provider' => ['value' => 'openrouter', 'type' => 'string'],
            'model' => ['value' => 'openai/gpt-4o-mini', 'type' => 'string'],
            'temperature' => ['value' => '0.3', 'type' => 'float'],
            'max_tokens' => ['value' => '4000', 'type' => 'integer'],
            'chunk_size' => ['value' => '5000', 'type' => 'integer'],
            'retry_count' => ['value' => '3', 'type' => 'integer'],
            'duplicate_threshold' => ['value' => '0.85', 'type' => 'float'],
            'queue_name' => ['value' => 'ai-import', 'type' => 'string'],
            'max_upload_size_mb' => ['value' => '50', 'type' => 'integer'],
            'default_difficulty' => ['value' => 'medium', 'type' => 'string'],
            'default_bloom_strategy' => ['value' => 'auto', 'type' => 'string'],
            'enable_explanation_generation' => ['value' => 'true', 'type' => 'boolean'],
            'enable_option_generation' => ['value' => 'true', 'type' => 'boolean'],
            'enable_translation' => ['value' => 'false', 'type' => 'boolean'],
        ];

        foreach ($defaults as $key => $data) {
            DB::table('ai_import_settings')->insert([
                'key' => $key,
                'value' => $data['value'],
                'type' => $data['type'],
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_import_settings');
    }
};
