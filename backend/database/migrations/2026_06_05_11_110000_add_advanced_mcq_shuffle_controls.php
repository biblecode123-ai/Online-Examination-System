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
        Schema::table('question_shuffle_rules', function (Blueprint $table) {
            // Advanced MCQ specific controls
            $table->json('choice_positions')->nullable(); // Specific position control for each choice
            $table->json('position_constraints')->nullable(); // Constraints on where choices can appear
            $table->enum('shuffle_strategy', ['random', 'weighted', 'pattern', 'fixed'])->default('random');
            $table->json('shuffle_weights')->nullable(); // Weight-based shuffling
            $table->json('position_patterns')->nullable(); // Pattern-based positioning
            $table->boolean('preserve_relative_order')->default(false); // Keep relative order of certain choices
            $table->json('fixed_positions')->nullable(); // Choices that must stay in specific positions
            $table->boolean('enable_adaptive_shuffling')->default(false); // Adaptive based on difficulty
            $table->json('adaptive_rules')->nullable(); // Rules for adaptive shuffling
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::table('question_shuffle_rules', function (Blueprint $table) {
            $table->dropColumn([
                'choice_positions',
                'position_constraints', 
                'shuffle_strategy',
                'shuffle_weights',
                'position_patterns',
                'preserve_relative_order',
                'fixed_positions',
                'enable_adaptive_shuffling',
                'adaptive_rules'
            ]);
        });
    }
};
