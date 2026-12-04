<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('leaderboards', 'category_id')) {
            return;
        }
        Schema::table('leaderboards', function (Blueprint $table) {
            $table->foreignId('category_id')->nullable()->after('exam_id')->constrained('exam_categories')->nullOnDelete();
            // Use raw SQL to avoid Doctrine DBAL enum type issues
            \DB::statement("ALTER TABLE leaderboards MODIFY COLUMN leaderboard_type VARCHAR(191) NULL");
            $table->index(['category_id', 'leaderboard_type'], 'leaderboards_category_type_index');
        });
    }

    public function down(): void
    {
        Schema::table('leaderboards', function (Blueprint $table) {
            $table->dropForeign(['category_id']);
            $table->dropIndex(['category_id', 'leaderboard_type']);
            $table->dropColumn('category_id');
        });
    }
};