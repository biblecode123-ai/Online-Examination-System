<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Invigilator management and examination supervision module.
 *
 * Additive only: no existing table is changed and no existing exam, attempt,
 * grading or result behaviour is touched. All tables link to the existing
 * `exams` and `users` tables.
 */
return new class extends Migration
{
    public function up(): void
    {
        // 1. Exam → teacher supervision assignments.
        if (! Schema::hasTable('exam_invigilators')) {
            Schema::create('exam_invigilators', function (Blueprint $table) {
                $table->id();
                $table->foreignId('exam_id')->constrained('exams')->cascadeOnDelete();
                $table->foreignId('teacher_id')->constrained('users')->cascadeOnDelete();
                $table->foreignId('assigned_by')->constrained('users')->cascadeOnDelete();
                $table->string('role', 20)->default('invigilator'); // lead | invigilator
                $table->string('status', 20)->default('pending');
                $table->boolean('conflict_override')->default(false);
                $table->foreignId('conflict_override_by')->nullable()->constrained('users')->nullOnDelete();
                $table->text('notes')->nullable();
                $table->timestamp('assigned_at')->nullable();
                $table->timestamp('accepted_at')->nullable();
                $table->timestamps();

                $table->unique(['exam_id', 'teacher_id']);
                $table->index(['teacher_id', 'status']);
                $table->index(['exam_id', 'status']);
            });
        }

        // 2. Invigilator's own duty attendance (check-in / check-out).
        if (! Schema::hasTable('exam_invigilator_attendance')) {
            Schema::create('exam_invigilator_attendance', function (Blueprint $table) {
                $table->id();
                $table->foreignId('exam_id')->constrained('exams')->cascadeOnDelete();
                $table->foreignId('invigilator_id')->constrained('users')->cascadeOnDelete();
                $table->timestamp('check_in_at')->nullable();
                $table->timestamp('check_out_at')->nullable();
                $table->string('attendance_status', 20)->default('present');
                $table->text('remarks')->nullable();
                $table->timestamps();

                $table->unique(['exam_id', 'invigilator_id']);
            });
        }

        // 3. Student attendance during the examination.
        if (! Schema::hasTable('exam_attendance')) {
            Schema::create('exam_attendance', function (Blueprint $table) {
                $table->id();
                $table->foreignId('exam_id')->constrained('exams')->cascadeOnDelete();
                $table->foreignId('student_id')->constrained('users')->cascadeOnDelete();
                $table->string('status', 20)->default('present');
                $table->timestamp('check_in_at')->nullable();
                $table->timestamp('check_out_at')->nullable();
                $table->text('remarks')->nullable();
                $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('corrected_at')->nullable();
                $table->timestamps();

                $table->unique(['exam_id', 'student_id']);
                $table->index(['exam_id', 'status']);
            });
        }

        // 4. Official supervision report (one per invigilator per exam).
        if (! Schema::hasTable('exam_invigilator_reports')) {
            Schema::create('exam_invigilator_reports', function (Blueprint $table) {
                $table->id();
                $table->foreignId('exam_id')->constrained('exams')->cascadeOnDelete();
                $table->foreignId('invigilator_id')->constrained('users')->cascadeOnDelete();
                $table->foreignId('assignment_id')->nullable()->constrained('exam_invigilators')->nullOnDelete();

                $table->unsignedInteger('total_registered')->default(0);
                $table->unsignedInteger('present_students')->default(0);
                $table->unsignedInteger('absent_students')->default(0);
                $table->unsignedInteger('late_students')->default(0);
                $table->unsignedInteger('excused_students')->default(0);
                $table->unsignedInteger('left_early_students')->default(0);

                $table->boolean('conducted_successfully')->nullable();
                $table->boolean('had_interruptions')->nullable();
                $table->text('interruptions_note')->nullable();
                $table->boolean('had_technical_problems')->nullable();
                $table->text('technical_issues')->nullable();
                $table->boolean('instructions_followed')->nullable();
                $table->boolean('suspicious_activities')->nullable();
                $table->boolean('misconduct_reported')->nullable();

                $table->timestamp('actual_start_time')->nullable();
                $table->timestamp('actual_end_time')->nullable();
                $table->text('general_observations')->nullable();
                $table->boolean('declaration_confirmed')->default(false);

                $table->string('status', 20)->default('submitted');
                $table->timestamp('submitted_at')->nullable();

                $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('reviewed_at')->nullable();
                $table->text('review_comments')->nullable();

                $table->text('clarification_request')->nullable();
                $table->timestamp('clarification_requested_at')->nullable();
                $table->foreignId('clarification_requested_by')->nullable()->constrained('users')->nullOnDelete();

                $table->timestamp('acknowledged_at')->nullable();
                $table->foreignId('acknowledged_by')->nullable()->constrained('users')->nullOnDelete();

                $table->timestamps();

                $table->unique(['exam_id', 'invigilator_id']);
                $table->index(['exam_id', 'status']);
            });
        }

        // 5. Cheating / examination incident reports.
        if (! Schema::hasTable('exam_incidents')) {
            Schema::create('exam_incidents', function (Blueprint $table) {
                $table->id();
                $table->string('reference', 40)->unique();
                $table->foreignId('exam_id')->constrained('exams')->cascadeOnDelete();
                $table->foreignId('student_id')->nullable()->constrained('users')->nullOnDelete();
                $table->foreignId('invigilator_id')->constrained('users')->cascadeOnDelete();

                $table->string('incident_type', 40);
                $table->string('severity', 20)->default('medium');
                $table->timestamp('incident_datetime');
                $table->string('location')->nullable();

                $table->text('description');
                $table->text('observed_by_invigilator')->nullable();
                $table->text('action_taken')->nullable();
                $table->text('witnesses')->nullable();
                $table->text('student_response')->nullable();
                $table->text('additional_observations')->nullable();

                $table->string('status', 30)->default('submitted');
                $table->boolean('is_allegation_only')->default(true);

                $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('reviewed_at')->nullable();
                $table->text('review_notes')->nullable();

                $table->foreignId('forwarded_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('forwarded_at')->nullable();

                $table->string('decision', 40)->nullable();
                $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('decided_at')->nullable();

                $table->timestamps();

                $table->index(['exam_id', 'status']);
                $table->index(['student_id', 'status']);
                $table->index(['invigilator_id']);
            });
        }

        // 6. Evidence files (private disk only, never a public URL).
        if (! Schema::hasTable('exam_incident_evidence')) {
            Schema::create('exam_incident_evidence', function (Blueprint $table) {
                $table->id();
                $table->foreignId('incident_id')->constrained('exam_incidents')->cascadeOnDelete();
                $table->foreignId('uploaded_by')->constrained('users')->cascadeOnDelete();
                $table->string('file_path');
                $table->string('original_filename');
                $table->string('mime_type', 120);
                $table->unsignedBigInteger('file_size')->default(0);
                $table->timestamps();

                $table->index('incident_id');
            });
        }

        // 7. Immutable review trail: notes, clarifications, responses, decisions.
        if (! Schema::hasTable('exam_incident_reviews')) {
            Schema::create('exam_incident_reviews', function (Blueprint $table) {
                $table->id();
                $table->foreignId('incident_id')->constrained('exam_incidents')->cascadeOnDelete();
                $table->foreignId('reviewer_id')->constrained('users')->cascadeOnDelete();
                $table->string('review_type', 40);
                $table->text('comments')->nullable();
                $table->string('decision', 60)->nullable();
                $table->boolean('is_supplementary')->default(true);
                $table->timestamps();

                $table->index('incident_id');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('exam_incident_reviews');
        Schema::dropIfExists('exam_incident_evidence');
        Schema::dropIfExists('exam_incidents');
        Schema::dropIfExists('exam_invigilator_reports');
        Schema::dropIfExists('exam_attendance');
        Schema::dropIfExists('exam_invigilator_attendance');
        Schema::dropIfExists('exam_invigilators');
    }
};
