<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ai_feature_routes', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('feature')->unique();
            $table->foreignUuid('primary_provider_id')->nullable()->constrained('ai_providers')->nullOnDelete();
            $table->string('primary_model')->nullable();
            $table->foreignUuid('fallback_provider_id')->nullable()->constrained('ai_providers')->nullOnDelete();
            $table->string('fallback_model')->nullable();
            $table->decimal('temperature', 4, 2)->default(0.7);
            $table->decimal('top_p', 4, 2)->default(1.0);
            $table->integer('max_tokens')->default(2048);
            $table->boolean('cache_enabled')->default(false);
            $table->integer('cache_minutes')->default(60);
            $table->boolean('enabled')->default(true);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_feature_routes');
    }
};
