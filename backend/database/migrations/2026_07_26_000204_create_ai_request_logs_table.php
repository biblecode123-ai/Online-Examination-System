<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ai_request_logs', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('feature')->nullable();
            $table->foreignUuid('provider_id')->nullable()->constrained('ai_providers')->nullOnDelete();
            $table->foreignUuid('api_key_id')->nullable()->constrained('ai_api_keys')->nullOnDelete();
            $table->string('model')->nullable();
            $table->integer('request_tokens')->default(0);
            $table->integer('response_tokens')->default(0);
            $table->integer('total_tokens')->default(0);
            $table->integer('latency_ms')->default(0);
            $table->string('status')->default('pending'); // pending, success, failed
            $table->text('error_message')->nullable();
            $table->boolean('cached')->default(false);
            $table->decimal('estimated_cost', 10, 6)->default(0);
            $table->timestamps();

            $table->index('feature');
            $table->index('provider_id');
            $table->index('status');
            $table->index('created_at');
            $table->index(['created_at', 'provider_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_request_logs');
    }
};
