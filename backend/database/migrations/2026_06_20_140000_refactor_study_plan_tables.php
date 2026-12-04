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
        $isMysql = DB::connection()->getDriverName() === 'mysql';

        // 1. Convert purpose to enum in study_plans
        // Use raw SQL to avoid Doctrine DBAL enum type issues
        DB::statement("UPDATE study_plans SET purpose = 'other' WHERE purpose NOT IN ('exit_exam', 'entrance_exam', 'mid_exam', 'final_exam', 'other')");
        if ($isMysql) {
            DB::statement("ALTER TABLE study_plans MODIFY COLUMN purpose ENUM('exit_exam', 'entrance_exam', 'mid_exam', 'final_exam', 'other') NOT NULL");
        }

        // 2. Convert status to enum in study_plans
        // Use raw SQL to avoid Doctrine DBAL enum type issues
        DB::statement("UPDATE study_plans SET status = 'active' WHERE status NOT IN ('active', 'completed', 'cancelled')");
        if ($isMysql) {
            DB::statement("ALTER TABLE study_plans MODIFY COLUMN status ENUM('active', 'completed', 'cancelled') NOT NULL");
        }

        // 3. Convert sub_topic_id to proper foreign key in study_plan_targets
        // Skip on fresh installs where table doesn't exist yet
        if (!Schema::hasTable('study_plan_targets')) {
            return;
        }
        
        // Only run if column exists and is not already a foreign key
        if (Schema::hasColumn('study_plan_targets', 'sub_topic_id')) {
            // Check if it's already a foreign key
            try {
                $foreignKeys = DB::select("SELECT CONSTRAINT_NAME FROM INFORMATION_SCHEMA.KEY_COLUMN_USAGE WHERE TABLE_NAME = 'study_plan_targets' AND COLUMN_NAME = 'sub_topic_id' AND CONSTRAINT_SCHEMA = DATABASE() AND CONSTRAINT_NAME LIKE 'fk_%'");
                
                if (empty($foreignKeys)) {
                    // Not a foreign key yet, convert it
                    Schema::table('study_plan_targets', function (Blueprint $table) {
                        // Drop existing index if it exists
                        try {
                            $table->dropIndex(['sub_topic_id']);
                        } catch (\Exception $e) {
                            // Index might not exist
                        }
                        
                        // Drop the column
                        $table->dropColumn('sub_topic_id');
                        
                        // Add as proper foreign key
                        $table->foreignId('sub_topic_id')->nullable()->constrained('sub_topics')->onDelete('cascade');
                    });
                }
            } catch (\Exception $e) {
                // Skip if there's any error (fresh install scenario)
            }
        }

        // 4. Rename 'order' to 'sort_order' in study_plan_tasks
        Schema::table('study_plan_tasks', function (Blueprint $table) {
            $table->renameColumn('order', 'sort_order');
        });

        // 5. Add completed_at to study_plan_tasks
        Schema::table('study_plan_tasks', function (Blueprint $table) {
            $table->timestamp('completed_at')->nullable()->after('status');
        });

        // 6. Add planned_minutes to study_plan_tasks
        Schema::table('study_plan_tasks', function (Blueprint $table) {
            $table->unsignedInteger('planned_minutes')->nullable()->after('end_time');
        });

        // 7. Rename 'end_time' to 'scheduled_time' in study_plan_notifications
        Schema::table('study_plan_notifications', function (Blueprint $table) {
            $table->renameColumn('end_time', 'scheduled_time');
        });

        // 8. Add check constraint for study_plan_targets integrity (MySQL 8.0.16+)
        // Note: This is a database-level constraint. We'll also add model-level validation.
        // For MySQL versions that don't support CHECK constraints, we'll rely on model validation.
        try {
            DB::statement("
                ALTER TABLE study_plan_targets
                ADD CONSTRAINT check_single_target 
                CHECK (
                    (target_type = 'course' AND course_id IS NOT NULL AND chapter_id IS NULL AND topic_id IS NULL AND sub_topic_id IS NULL) OR
                    (target_type = 'chapter' AND course_id IS NULL AND chapter_id IS NOT NULL AND topic_id IS NULL AND sub_topic_id IS NULL) OR
                    (target_type = 'topic' AND course_id IS NULL AND chapter_id IS NULL AND topic_id IS NOT NULL AND sub_topic_id IS NULL) OR
                    (target_type = 'sub_topic' AND course_id IS NULL AND chapter_id IS NULL AND topic_id IS NULL AND sub_topic_id IS NOT NULL)
                )
            ");
        } catch (\Exception $e) {
            // If CHECK constraint is not supported, log and continue (model validation will handle it)
            \Log::warning('CHECK constraint not supported, relying on model validation: ' . $e->getMessage());
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // Reverse changes in reverse order

        // 8. Remove check constraint
        try {
            DB::statement("ALTER TABLE study_plan_targets DROP CONSTRAINT check_single_target");
        } catch (\Exception $e) {
            // Ignore if constraint doesn't exist
        }

        // 7. Reverse rename in study_plan_notifications
        Schema::table('study_plan_notifications', function (Blueprint $table) {
            $table->renameColumn('scheduled_time', 'end_time');
        });

        // 6. Remove planned_minutes from study_plan_tasks
        Schema::table('study_plan_tasks', function (Blueprint $table) {
            $table->dropColumn('planned_minutes');
        });

        // 5. Remove completed_at from study_plan_tasks
        Schema::table('study_plan_tasks', function (Blueprint $table) {
            $table->dropColumn('completed_at');
        });

        // 4. Reverse rename in study_plan_tasks
        Schema::table('study_plan_tasks', function (Blueprint $table) {
            $table->renameColumn('sort_order', 'order');
        });

        // 3. Reverse sub_topic_id foreign key in study_plan_targets
        Schema::table('study_plan_targets', function (Blueprint $table) {
            $table->dropForeign(['sub_topic_id']);
            $table->dropColumn('sub_topic_id');
            
            // Recreate as unsignedBigInteger if it doesn't exist
            if (!Schema::hasColumn('study_plan_targets', 'sub_topic_id')) {
                $table->unsignedBigInteger('sub_topic_id')->nullable()->index();
            }
        });

        if (DB::connection()->getDriverName() === 'mysql') {
            // 2. Reverse status enum in study_plans
            // Use raw SQL to avoid Doctrine DBAL enum type issues
            DB::statement("ALTER TABLE study_plans MODIFY COLUMN status VARCHAR(255) NOT NULL");

            // 1. Reverse purpose enum in study_plans
            // Use raw SQL to avoid Doctrine DBAL enum type issues
            DB::statement("ALTER TABLE study_plans MODIFY COLUMN purpose VARCHAR(255) NOT NULL");
        }
    }
};
