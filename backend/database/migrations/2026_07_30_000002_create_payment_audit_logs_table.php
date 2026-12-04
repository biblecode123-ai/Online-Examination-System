<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payment_audit_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('payment_id')
                ->constrained('subscription_payments')
                ->cascadeOnDelete();
            $table->foreignId('actor_id')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();
            $table->string('actor_type')->default('system')
                ->comment('admin|student|system');
            $table->string('event')
                ->comment('submitted|approved|rejected|re_upload_requested|re_uploaded|screenshot_viewed');
            $table->string('old_status')->nullable();
            $table->string('new_status')->nullable();
            $table->text('notes')->nullable();
            $table->json('metadata')->nullable()
                ->comment('Extra data: rejection_reason, plan_id, amount etc.');
            $table->timestamp('created_at')->useCurrent();

            // Indexes for fast lookups
            $table->index('payment_id');
            $table->index('actor_id');
            $table->index('event');
            $table->index('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payment_audit_logs');
    }
};
