<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ai_content_suggestions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('question_id')->constrained()->cascadeOnDelete();
            $table->string('type');
            $table->text('old_value')->nullable();
            $table->json('suggested_value');
            $table->decimal('confidence_score', 3, 2)->default(0);
            $table->enum('status', ['pending', 'approved', 'rejected'])->default('pending');
            $table->string('generated_by')->default('ai');
            $table->text('rejection_reason')->nullable();
            $table->timestamps();

            $table->index(['question_id', 'status']);
            $table->index(['status', 'type']);
            $table->index('confidence_score');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_content_suggestions');
    }
};
