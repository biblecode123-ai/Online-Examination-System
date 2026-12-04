<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ai_api_keys', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('provider_id')->constrained('ai_providers')->cascadeOnDelete();
            $table->string('name');
            $table->text('encrypted_api_key');
            $table->integer('priority')->default(0);
            $table->bigInteger('daily_limit')->nullable();
            $table->bigInteger('monthly_limit')->nullable();
            $table->bigInteger('used_today')->default(0);
            $table->bigInteger('used_this_month')->default(0);
            $table->bigInteger('remaining_requests')->nullable();
            $table->bigInteger('remaining_tokens')->nullable();
            $table->integer('failure_count')->default(0);
            $table->timestamp('last_used_at')->nullable();
            $table->timestamp('last_failed_at')->nullable();
            $table->timestamp('cooldown_until')->nullable();
            $table->string('status')->default('active'); // active, inactive, expired, revoked
            $table->boolean('is_backup')->default(false);
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index('provider_id');
            $table->index('status');
            $table->index('priority');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_api_keys');
    }
};
