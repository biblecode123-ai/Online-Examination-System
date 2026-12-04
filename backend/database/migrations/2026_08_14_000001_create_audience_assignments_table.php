<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Polymorphic pivot that records which students are explicitly assigned
     * to a piece of audience=specific content. The audienceable_* columns
     * keep this reusable for any future content type (exams, study
     * materials, quizzes, videos, …) without extra tables.
     */
    public function up()
    {
        Schema::create('audience_assignments', function (Blueprint $table) {
            $table->id();
            $table->morphs('audienceable');
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['audienceable_type', 'audienceable_id', 'user_id'], 'audience_assignment_unique');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down()
    {
        Schema::dropIfExists('audience_assignments');
    }
};
