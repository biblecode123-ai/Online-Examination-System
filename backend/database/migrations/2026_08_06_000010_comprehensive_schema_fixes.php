<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // ──────────────────────────────────────────────────
        // 1. Add missing foreign keys
        // ──────────────────────────────────────────────────

        // study_materials.sub_topic_id → sub_topics.id
        Schema::table('study_materials', function (Blueprint $table) {
            if (Schema::hasColumn('study_materials', 'sub_topic_id')) {
                $fkName = $this->getForeignKeyName('study_materials', 'sub_topic_id');
                if (!$fkName) {
                    $table->foreign('sub_topic_id')->references('id')->on('sub_topics')->nullOnDelete();
                }
            }
        });

        // study_material_analyses.study_material_id → study_materials.id
        // study_material_analyses.user_id → users.id
        Schema::table('study_material_analyses', function (Blueprint $table) {
            if (!$this->getForeignKeyName('study_material_analyses', 'study_material_id')) {
                $table->foreign('study_material_id')->references('id')->on('study_materials')->cascadeOnDelete();
            }
            if (!$this->getForeignKeyName('study_material_analyses', 'user_id')) {
                $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
            }
        });

        // adaptive_learning_sessions.study_plan_task_id → study_plan_tasks.id
        Schema::table('adaptive_learning_sessions', function (Blueprint $table) {
            if (!$this->getForeignKeyName('adaptive_learning_sessions', 'study_plan_task_id')) {
                $table->foreign('study_plan_task_id')->references('id')->on('study_plan_tasks')->nullOnDelete();
            }
        });

        if (Schema::hasTable('tutor_sessions')) {
            Schema::table('tutor_sessions', function (Blueprint $table) {
                if (!$this->getForeignKeyName('tutor_sessions', 'user_id')) {
                    $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
                }
            });
        }

        // ──────────────────────────────────────────────────
        // 2. Fix conflicting subscriptions.plan_id FK
        //    Drop any duplicate FK on plan_id, ensure RESTRICT FK exists
        // ──────────────────────────────────────────────────────────────────

        Schema::table('subscriptions', function (Blueprint $table) {
            $fks = $this->getAllForeignKeys('subscriptions');
            foreach ($fks as $fkName => $fkDetails) {
                if (str_contains($fkName, 'plan_id') && $fkName !== 'subscriptions_plan_id_foreign') {
                    $table->dropForeign($fkName);
                }
            }
            if (!$this->getForeignKeyName('subscriptions', 'plan_id')) {
                $table->foreign('plan_id')->references('id')->on('plans')->restrictOnUpdate()->cascadeOnDelete();
            }
        });
    }

    public function down(): void
    {
        Schema::table('study_materials', function (Blueprint $table) {
            $table->dropForeign(['sub_topic_id']);
        });

        Schema::table('study_material_analyses', function (Blueprint $table) {
            $table->dropForeign(['study_material_id']);
            $table->dropForeign(['user_id']);
        });

        Schema::table('adaptive_learning_sessions', function (Blueprint $table) {
            $table->dropForeign(['study_plan_task_id']);
        });

        if (Schema::hasTable('tutor_sessions')) {
            Schema::table('tutor_sessions', function (Blueprint $table) {
                $table->dropForeign(['user_id']);
            });
        }

        Schema::table('subscriptions', function (Blueprint $table) {
            $table->dropForeign('subscriptions_plan_id_foreign');
            $table->foreign('plan_id')->references('id')->on('plans')->nullOnDelete();
        });
    }

    private function getForeignKeyName(string $table, string $column): ?string
    {
        $results = $this->getAllForeignKeys($table);
        foreach ($results as $name => $details) {
            if ($details['column'] === $column) {
                return $name;
            }
        }
        return null;
    }

    private function getAllForeignKeys(string $table): array
    {
        $connection = config('database.default');
        $database = config("database.connections.$connection.database");

        $rows = \DB::connection($connection)->select(
            "SELECT CONSTRAINT_NAME, COLUMN_NAME 
             FROM INFORMATION_SCHEMA.KEY_COLUMN_USAGE 
             WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ? AND REFERENCED_TABLE_NAME IS NOT NULL",
            [$database, $table]
        );

        $foreignKeys = [];
        foreach ($rows as $row) {
            $foreignKeys[$row->CONSTRAINT_NAME] = ['column' => $row->COLUMN_NAME];
        }
        return $foreignKeys;
    }
};
