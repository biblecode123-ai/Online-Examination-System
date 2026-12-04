<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('enrollment_histories')) {
            return;
        }

        Schema::create('enrollment_histories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('from_department_id')->nullable()->constrained('departments')->nullOnDelete();
            $table->foreignId('from_academic_level_id')->nullable()->constrained('academic_levels')->nullOnDelete();
            $table->foreignId('from_academic_section_id')->nullable()->constrained('academic_sections')->nullOnDelete();
            $table->string('from_academic_year')->nullable();
            $table->foreignId('to_department_id')->nullable()->constrained('departments')->nullOnDelete();
            $table->foreignId('to_academic_level_id')->nullable()->constrained('academic_levels')->nullOnDelete();
            $table->foreignId('to_academic_section_id')->nullable()->constrained('academic_sections')->nullOnDelete();
            $table->string('to_academic_year')->nullable();
            $table->string('action_type', 30); // transfer | promotion | enrollment | unenroll
            $table->text('reason')->nullable();
            $table->date('effective_date')->nullable();
            $table->foreignId('authorized_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['user_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('enrollment_histories');
    }
};
