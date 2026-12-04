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
        // Check if table exists, if not create it, otherwise alter it
        if (!Schema::hasTable('study_sessions')) {
            Schema::create('study_sessions', function (Blueprint $table) {
                $table->id();
                $table->foreignId('user_id')->constrained()->cascadeOnDelete();
                $table->foreignId('study_plan_task_id')->nullable()->constrained()->nullOnDelete();
                $table->foreignId('study_material_id')->nullable()->constrained()->nullOnDelete();
                
                // Session type
                $table->enum('session_type', [
                    'note_viewed',
                    'material_opened',
                    'pdf_opened',
                    'video_viewed',
                    'practice_session',
                    'quiz_session',
                    'revision_session'
                ])->default('note_viewed');
                
                // Timing
                $table->timestamp('started_at')->nullable();
                $table->timestamp('ended_at')->nullable();
                $table->integer('duration_seconds')->default(0);
                
                // Progress tracking
                $table->integer('completion_percentage')->default(0);
                
                // Additional metadata
                $table->json('metadata')->nullable();
                
                // Indexes
                $table->index(['user_id', 'session_type'], 'user_session_type_idx');
                $table->index(['study_plan_task_id', 'session_type'], 'task_session_type_idx');
                $table->index(['study_material_id', 'session_type'], 'material_session_type_idx');
                $table->index('started_at', 'started_at_idx');
                
                $table->timestamps();
                $table->softDeletes();
            });
        } else {
            // Table exists, alter it
            Schema::table('study_sessions', function (Blueprint $table) {
                // Add user_id if not exists
                if (!Schema::hasColumn('study_sessions', 'user_id')) {
                    $table->foreignId('user_id')->constrained()->cascadeOnDelete()->after('id');
                }

                // Add study_material_id
                if (!Schema::hasColumn('study_sessions', 'study_material_id')) {
                    $table->foreignId('study_material_id')->nullable()->constrained()->nullOnDelete()->after('study_plan_task_id');
                }

                // Make study_plan_task_id nullable
                if (Schema::hasColumn('study_sessions', 'study_plan_task_id')) {
                    $table->foreignId('study_plan_task_id')->nullable()->change();
                }

                // Add session_type
                if (!Schema::hasColumn('study_sessions', 'session_type')) {
                    $table->enum('session_type', [
                        'note_viewed',
                        'material_opened',
                        'pdf_opened',
                        'video_viewed',
                        'practice_session',
                        'quiz_session',
                        'revision_session'
                    ])->default('note_viewed')->after('study_material_id');
                }

                // Add duration_seconds
                if (!Schema::hasColumn('study_sessions', 'duration_seconds')) {
                    $table->integer('duration_seconds')->default(0)->after('ended_at');
                }

                // Add completion_percentage
                if (!Schema::hasColumn('study_sessions', 'completion_percentage')) {
                    $table->integer('completion_percentage')->default(0)->after('duration_seconds');
                }

                // Add metadata
                if (!Schema::hasColumn('study_sessions', 'metadata')) {
                    $table->json('metadata')->nullable()->after('completion_percentage');
                }

                // Add soft deletes
                if (!Schema::hasColumn('study_sessions', 'deleted_at')) {
                    $table->softDeletes();
                }

                // Add indexes only if they don't exist
                try {
                    $table->index(['user_id', 'session_type'], 'user_session_type_idx');
                } catch (\Exception $e) {
                    // Index might already exist
                }

                try {
                    $table->index(['study_plan_task_id', 'session_type'], 'task_session_type_idx');
                } catch (\Exception $e) {
                    // Index might already exist
                }

                try {
                    $table->index(['study_material_id', 'session_type'], 'material_session_type_idx');
                } catch (\Exception $e) {
                    // Index might already exist
                }

                try {
                    $table->index('started_at', 'started_at_idx');
                } catch (\Exception $e) {
                    // Index might already exist
                }
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('study_sessions');
    }
};
