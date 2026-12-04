<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('student_enrollments')) {
            return;
        }

        Schema::create('student_enrollments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('department_id')->nullable()->constrained('departments')->nullOnDelete();
            $table->foreignId('academic_level_id')->nullable()->constrained('academic_levels')->nullOnDelete();
            $table->foreignId('academic_section_id')->nullable()->constrained('academic_sections')->nullOnDelete();
            $table->string('academic_year')->nullable(); // academic calendar year label (e.g. 2019 E.C.)
            $table->string('enrollment_status', 30)->default('active'); // active | completed | transferred | promoted | inactive
            $table->date('start_date')->nullable();
            $table->date('end_date')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['user_id', 'enrollment_status']);
            $table->index(['department_id', 'academic_level_id', 'academic_section_id'], 'se_dept_level_section_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('student_enrollments');
    }
};
