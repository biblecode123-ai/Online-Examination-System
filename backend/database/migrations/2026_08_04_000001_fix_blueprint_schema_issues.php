<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        // 1. Add 'name' column back to blueprints (dropped in redesign)
        if (! Schema::hasColumn('blueprints', 'name')) {
            Schema::table('blueprints', function (Blueprint $table) {
                $table->string('name')->nullable()->after('department_id');
            });
        }

        // 2. Make blueprints.department_id NOT NULL (was made nullable in redesign)
        //    Only safe if there are no orphaned rows with null department_id
        $orphaned = DB::table('blueprints')->whereNull('department_id')->count();
        if ($orphaned === 0) {
            Schema::table('blueprints', function (Blueprint $table) {
                $table->foreignId('department_id')->nullable(false)->change();
            });
        }

        // 3. Recreate blueprint_question pivot table (dropped in redesign, never recreated)
        if (! Schema::hasTable('blueprint_question')) {
            Schema::create('blueprint_question', function (Blueprint $table) {
                $table->id();
                $table->foreignId('question_id')->constrained()->cascadeOnDelete();
                $table->foreignId('blueprint_area_id')->constrained()->cascadeOnDelete();
                $table->foreignId('competency_id')->nullable()->constrained('blueprint_competencies')->nullOnDelete();
                $table->decimal('weight', 5, 2)->default(1.00);
                $table->timestamps();
                $table->unique(['question_id', 'blueprint_area_id']);
                $table->index('blueprint_area_id');
                $table->index('competency_id');
            });
        }

        // 4. Standardize 'attitude_items' -> 'affective_items' in blueprint_item_distributions
        if (Schema::hasColumn('blueprint_item_distributions', 'attitude_items')
            && ! Schema::hasColumn('blueprint_item_distributions', 'affective_items')) {
            Schema::table('blueprint_item_distributions', function (Blueprint $table) {
                $table->renameColumn('attitude_items', 'affective_items');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('blueprint_question');

        Schema::table('blueprint_item_distributions', function (Blueprint $table) {
            if (Schema::hasColumn('blueprint_item_distributions', 'affective_items')) {
                $table->renameColumn('affective_items', 'attitude_items');
            }
        });

        Schema::table('blueprints', function (Blueprint $table) {
            $table->dropColumn('name');
            $table->foreignId('department_id')->nullable()->change();
        });
    }
};
