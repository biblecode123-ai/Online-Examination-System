<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        if (!Schema::hasTable('exam_shuffle_settings')) {
            Schema::create('exam_shuffle_settings', function (Blueprint $table) {
                $table->id();
                $table->foreignId('exam_id')->constrained('exams')->onDelete('cascade');
                $table->boolean('shuffle_questions')->default(false);
                $table->boolean('shuffle_options')->default(false);
                $table->enum('shuffle_type', ['all', 'specific', 'none'])->default('none');
                $table->json('shuffle_specific_questions')->nullable(); // Array of question IDs to shuffle
                $table->boolean('enabled')->default(true);
                $table->foreignId('created_by')->constrained('users')->onDelete('cascade');
                $table->timestamps();
                $table->softDeletes();
                
                // Indexes
                $table->index('exam_id');
                $table->index('enabled');
                $table->index(['exam_id', 'enabled']);
            });
        }

        if (!Schema::hasTable('question_shuffle_rules')) {
            Schema::create('question_shuffle_rules', function (Blueprint $table) {
                $table->id();
                $table->foreignId('exam_id')->constrained('exams')->onDelete('cascade');
                $table->foreignId('question_id')->constrained('questions')->onDelete('cascade');
                $table->boolean('shuffle_options')->default(true); // Override exam-level setting
                $table->json('option_groups')->nullable(); // Group related options that stay together
                $table->boolean('keep_correct_position')->default(false); // Keep correct answer in original position
                $table->text('shuffle_notes')->nullable(); // Notes for admins
                $table->foreignId('created_by')->constrained('users')->onDelete('cascade');
                $table->timestamps();
                $table->softDeletes();
                
                // Indexes
                $table->index(['exam_id', 'question_id']);
                $table->index('question_id');
                $table->unique(['exam_id', 'question_id']); // One rule per question per exam
            });
        }
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::dropIfExists('question_shuffle_rules');
        Schema::dropIfExists('exam_shuffle_settings');
    }
};
