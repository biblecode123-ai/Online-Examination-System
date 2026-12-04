<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('study_plans')) {
            Schema::create('study_plans', function (Blueprint $table) {
                $table->id();
                $table->foreignId('student_id')->constrained('users')->onDelete('cascade');
                $table->foreignId('blueprint_id')->constrained('blueprints')->onDelete('cascade');
                $table->date('exam_date');
                $table->integer('daily_hours');
                $table->string('status')->default('active'); // active, paused, completed
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('study_plans');
    }
};
