<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('student_testimonials')) {
            Schema::create('student_testimonials', function (Blueprint $table) {
                $table->id();
                $table->foreignId('student_id')->constrained('users')->cascadeOnDelete();
                $table->text('testimonial');
                $table->integer('rating')->default(5);
                $table->boolean('is_approved')->default(false);
                $table->boolean('is_featured')->default(false);
                $table->string('student_name')->nullable();
                $table->string('student_avatar')->nullable();
                $table->string('course_or_exam')->nullable();
                $table->timestamps();
                $table->softDeletes();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('student_testimonials');
    }
};
