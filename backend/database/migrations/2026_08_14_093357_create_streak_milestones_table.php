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
        Schema::create('streak_milestones', function (Blueprint $table) {
            $table->id();
            
            // Milestone configuration
            $table->unsignedInteger('required_days')->default(5); // Required consecutive days
            $table->unsignedBigInteger('reward_xp')->default(50); // XP reward
            $table->string('name', 100)->default('5 Day Streak'); // Display name
            $table->text('description')->nullable();
            
            // Admin controls
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('sort_order')->default(0); // For ordering in admin UI
            
            $table->timestamps();
            
            // Ensure unique required days
            $table->unique('required_days');
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::dropIfExists('streak_milestones');
    }
};
