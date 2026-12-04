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
        // Drop the feedback table if it exists
        Schema::dropIfExists('feedback');
        
        // Create the student_testimonials table
        Schema::create('student_testimonials', function (Blueprint $table) {
            $table->id();
            $table->foreignId('student_id')->constrained('users')->onDelete('cascade');
            $table->text('testimonial')->notNull();
            $table->integer('rating')->notNull()->check('rating >= 1 and rating <= 5');
            $table->boolean('is_approved')->default(false);
            $table->boolean('is_featured')->default(false);
            $table->string('student_name')->nullable(); // Allow anonymous testimonials
            $table->string('student_avatar')->nullable();
            $table->string('course_or_exam')->nullable(); // What the testimonial is about
            $table->timestamps();
            $table->softDeletes();
            
            // Indexes for performance
            $table->index('student_id');
            $table->index('rating');
            $table->index('is_approved');
            $table->index('is_featured');
            $table->index(['is_approved', 'is_featured']);
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::dropIfExists('student_testimonials');
        
        // Recreate the original feedback table if needed
        Schema::create('feedback', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->onDelete('cascade');
            $table->text('message');
            $table->enum('type', ['complaint', 'suggestion', 'praise'])->default('suggestion');
            $table->enum('status', ['pending', 'reviewed', 'resolved'])->default('pending');
            $table->timestamps();
            $table->softDeletes();
        });
    }
};
