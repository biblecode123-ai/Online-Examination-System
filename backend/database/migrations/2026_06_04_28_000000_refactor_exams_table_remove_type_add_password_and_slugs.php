<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        // 1. Add password column to exams table
        Schema::table('exams', function (Blueprint $table) {
            $table->string('password')->nullable()->after('exam_title');
        });

        // 2. Add slug column to exam_categories table
        Schema::table('exam_categories', function (Blueprint $table) {
            $table->string('slug')->nullable()->unique()->after('name');
        });

        // 3. Populate slugs for existing categories
        $categories = DB::table('exam_categories')->get();
        foreach ($categories as $category) {
            $slug = strtolower(str_replace(' ', '-', $category->name));
            DB::table('exam_categories')
                ->where('id', $category->id)
                ->update(['slug' => $slug]);
        }

        // 4. Remove exam_type from exams table
        // We do this last to ensure we don't lose data if needed for migration logic (though not strictly needed here)
        Schema::table('exams', function (Blueprint $table) {
            $table->dropColumn('exam_type');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('exams', function (Blueprint $table) {
            $table->enum('exam_type', ['normal', 'gaming', 'daily_quiz'])->default('normal')->after('category_id');
            $table->dropColumn('password');
        });

        Schema::table('exam_categories', function (Blueprint $table) {
            $table->dropColumn('slug');
        });
    }
};
