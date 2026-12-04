<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('study_plans', function (Blueprint $table) {
            $table->id();
            $table->foreignId('student_id')->constrained('users')->onDelete('cascade');
            $table->string('purpose')->index(); // exit_exam, entrance_exam, final_exam, mid_exam, other
            $table->foreignId('department_id')->constrained()->onDelete('cascade');
            $table->string('stream')->nullable()->index();
            $table->date('exam_date')->nullable();
            $table->string('status')->default('active')->index(); // active, completed, cancelled
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('study_plans');
    }
};
