<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Enforces referential integrity between topics, questions, and exams:
     * - Each question MUST belong to a topic (NOT NULL)
     * - Each question MUST belong to an exam (NOT NULL)
     * - Cascading deletes maintain data consistency
     */
    public function up(): void
    {
        // Skip this migration on fresh installs - the base migration already has correct structure
        if (!Schema::hasTable('questions')) {
            return;
        }

        // Only run on existing databases with old nullable structure
        // Check if exam_id exists and is nullable (old structure)
        if (!Schema::hasColumn('questions', 'exam_id') || !Schema::hasColumn('questions', 'topic_id')) {
            return;
        }

        // Step 1: Delete orphaned questions (questions without exam or topic)
        // These violate the business rules and cannot be properly associated
        try {
            DB::statement("DELETE FROM questions WHERE exam_id IS NULL OR topic_id IS NULL");
        } catch (\Exception $e) {
            // Ignore errors on fresh install
        }

        // Step 2-5: Only modify if foreign keys exist (existing database)
        try {
            // Check if we need to modify (old nullable structure)
            $examIdNullable = DB::select("SELECT IS_NULLABLE FROM INFORMATION_SCHEMA.COLUMNS 
                WHERE TABLE_NAME = 'questions' AND COLUMN_NAME = 'exam_id' AND TABLE_SCHEMA = DATABASE()");
            
            if (!empty($examIdNullable) && $examIdNullable[0]->IS_NULLABLE === 'YES') {
                // Old structure detected - needs migration
                Schema::table('questions', function (Blueprint $table) {
                    $table->dropForeign(['exam_id']);
                    $table->dropColumn('exam_id');
                });

                Schema::table('questions', function (Blueprint $table) {
                    $table->foreignId('exam_id')
                        ->constrained('exams')
                        ->cascadeOnDelete()
                        ->after('id');
                });

                Schema::table('questions', function (Blueprint $table) {
                    $table->dropForeign(['topic_id']);
                });

                Schema::table('questions', function (Blueprint $table) {
                    $table->foreignId('topic_id')
                        ->constrained('topics')
                        ->cascadeOnDelete()
                        ->after('exam_id');
                });
            }
        } catch (\Exception $e) {
            // Ignore errors on fresh install where structure is already correct
        }

        // Step 6: Ensure order_number has proper default (safe to run always)
        if (Schema::hasColumn('questions', 'order_number')) {
            // Use raw SQL to avoid Doctrine DBAL enum type issues
            \DB::statement("ALTER TABLE questions MODIFY COLUMN order_number INT NOT NULL DEFAULT 0");
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // Skip on fresh installs
        if (!Schema::hasTable('questions')) {
            return;
        }

        // Restore nullable constraints (not recommended for production with data)
        try {
            if (Schema::hasColumn('questions', 'exam_id')) {
                Schema::table('questions', function (Blueprint $table) {
                    $table->dropForeign(['exam_id']);
                    $table->dropColumn('exam_id');
                });

                Schema::table('questions', function (Blueprint $table) {
                    $table->foreignId('exam_id')
                        ->nullable()
                        ->constrained('exams')
                        ->cascadeOnDelete()
                        ->after('id');
                });
            }

            if (Schema::hasColumn('questions', 'topic_id')) {
                Schema::table('questions', function (Blueprint $table) {
                    $table->dropForeign(['topic_id']);
                });

                Schema::table('questions', function (Blueprint $table) {
                    $table->foreignId('topic_id')
                        ->nullable()
                        ->constrained('topics')
                        ->cascadeOnDelete()
                        ->after('exam_id');
                });
            }
        } catch (\Exception $e) {
            // Ignore errors
        }
    }
};
