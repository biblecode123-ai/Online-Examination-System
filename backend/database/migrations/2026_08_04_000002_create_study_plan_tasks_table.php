<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('study_plan_tasks')) {
            Schema::create('study_plan_tasks', function (Blueprint $table) {
                $table->id();
                $table->foreignId('study_plan_id')->constrained('study_plans')->onDelete('cascade');
                $table->foreignId('topic_id')->constrained('topics')->onDelete('cascade');
                $table->date('due_date');
                $table->string('task_type'); // theory, practice, revision
                $table->string('status')->default('pending'); // pending, completed, skipped
                $table->timestamp('completed_at')->nullable();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('study_plan_tasks');
    }
};
