<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

return new class extends Migration {
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        // 1. Update exam_categories table
        Schema::table('exam_categories', function (Blueprint $table) {
            if (!Schema::hasColumn('exam_categories', 'slug')) {
                 $table->string('slug', 191)->unique()->after('name')->nullable();
            }
            if (!Schema::hasColumn('exam_categories', 'status')) {
                $table->enum('status', ['active', 'inactive', 'draft'])->default('active')->after('description');
            }
        });

        // Populate slugs for existing categories
        $categories = DB::table('exam_categories')->get();
        foreach ($categories as $category) {
            DB::table('exam_categories')
                ->where('id', $category->id)
                ->update(['slug' => Str::slug($category->name)]);
        }

        // Make slug non-nullable after population
        // Note: unique() is NOT called here because it was already added when the column was created
        // Use raw SQL to avoid Doctrine DBAL enum type issues
            \DB::statement("ALTER TABLE exam_categories MODIFY COLUMN slug VARCHAR(191) NOT NULL");

        // 2. Update exam_attempts table
        // Note: Changing ENUMs in Laravel/MySQL can be tricky. We'll use a raw statement for the enum update.
        // We add 'real_exam' to the mode.
        if (Schema::hasColumn('exam_attempts', 'mode')) {
            DB::statement("ALTER TABLE exam_attempts MODIFY COLUMN mode ENUM('study', 'test', 'gaming', 'real_exam') DEFAULT 'test'");
        } else {
            // Add the mode column if it doesn't exist
            Schema::table('exam_attempts', function (Blueprint $table) {
                $table->enum('mode', ['study', 'test', 'gaming', 'real_exam'])->default('test')->after('user_id');
            });
        }

        Schema::table('exam_attempts', function (Blueprint $table) {
            if (!Schema::hasColumn('exam_attempts', 'source')) {
                $table->string('source')->nullable()->after('mode')->comment('Subdomain/Category source');
            }
            if (!Schema::hasColumn('exam_attempts', 'points')) {
                $table->integer('points')->default(0)->after('score')->comment('Points for Game Mode');
            }
            if (!Schema::hasColumn('exam_attempts', 'current_question_index')) {
                $table->integer('current_question_index')->default(0)->after('points');
            }
            if (!Schema::hasColumn('exam_attempts', 'status')) {
                $table->enum('attempt_status', ['active', 'completed'])->default('active')->after('current_question_index');
            }
        });

        // 3. Update users table (Premium status is already there, but we ensure it's correct)
        Schema::table('users', function (Blueprint $table) {
            if (!Schema::hasColumn('users', 'is_premium')) {
                $table->boolean('is_premium')->default(false)->after('is_active');
            }
            if (!Schema::hasColumn('users', 'premium_expires_at')) {
                $table->timestamp('premium_expires_at')->nullable()->after('is_premium');
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('exam_categories', function (Blueprint $table) {
            $table->dropColumn(['slug', 'status']);
        });

        DB::statement("ALTER TABLE exam_attempts MODIFY COLUMN mode ENUM('study', 'test', 'gaming') DEFAULT 'test'");

        Schema::table('exam_attempts', function (Blueprint $table) {
            $table->dropColumn(['source', 'points', 'current_question_index', 'attempt_status']);
        });
    }
};
