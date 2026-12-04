<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ai_providers', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('name');
            $table->string('slug')->unique();
            $table->string('website')->nullable();
            $table->string('category')->nullable();
            $table->string('base_url')->nullable();
            $table->string('default_model')->nullable();
            $table->integer('priority')->default(0);
            $table->boolean('supports_chat')->default(false);
            $table->boolean('supports_stream')->default(false);
            $table->boolean('supports_vision')->default(false);
            $table->boolean('supports_embeddings')->default(false);
            $table->boolean('supports_audio')->default(false);
            $table->boolean('supports_image_generation')->default(false);
            $table->boolean('supports_function_calling')->default(false);
            $table->boolean('supports_json')->default(false);
            $table->boolean('enabled')->default(true);
            $table->string('health_status')->default('unknown'); // unknown, healthy, degraded, down
            $table->text('description')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_providers');
    }
};
