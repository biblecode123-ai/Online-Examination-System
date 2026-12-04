<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ai_usage_statistics', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('provider_id')->nullable()->constrained('ai_providers')->nullOnDelete();
            $table->string('feature')->nullable();
            $table->date('date');
            $table->integer('total_requests')->default(0);
            $table->integer('successful_requests')->default(0);
            $table->integer('failed_requests')->default(0);
            $table->integer('total_tokens')->default(0);
            $table->integer('total_latency_ms')->default(0);
            $table->decimal('estimated_cost', 12, 6)->default(0);
            $table->timestamps();

            $table->unique(['provider_id', 'feature', 'date']);
            $table->index('date');
            $table->index(['provider_id', 'date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_usage_statistics');
    }
};
