<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Per-student delivery ledger for new-question Telegram notifications
 * (Workflow B).
 *
 * The UNIQUE(question_id, user_id, notification_type) constraint is the
 * idempotency guarantee: duplicated events, job retries and scheduler
 * re-runs can never notify the same student twice about the same question.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('telegram_question_deliveries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('question_id')->constrained('questions')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('department_id')->nullable()->constrained('departments')->nullOnDelete();
            $table->string('telegram_chat_id');
            $table->string('notification_type')->default('new_question');
            // pending, sending, sent, failed, skipped
            $table->string('status')->default('pending')->index();
            $table->unsignedInteger('attempts')->default(0);
            $table->timestamp('sent_at')->nullable();
            $table->string('telegram_message_id')->nullable();
            $table->text('error_message')->nullable();
            $table->timestamps();

            // Idempotency: one delivery record per question+user+type. Ever.
            $table->unique(['question_id', 'user_id', 'notification_type'], 'uq_telegram_question_delivery');
            $table->index(['question_id', 'status']);
            $table->index('department_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('telegram_question_deliveries');
    }
};
