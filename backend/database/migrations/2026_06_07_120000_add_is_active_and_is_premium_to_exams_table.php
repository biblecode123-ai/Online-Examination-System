<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up(): void
    {
        Schema::table('exams', function (Blueprint $table) {
            if (!Schema::hasColumn('exams', 'is_active')) {
                $table->boolean('is_active')->default(true)->after('exam_type');
            }
            if (!Schema::hasColumn('exams', 'is_premium')) {
                $table->boolean('is_premium')->default(false)->after('is_active');
            }
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down(): void
    {
        Schema::table('exams', function (Blueprint $table) {
            if (Schema::hasColumn('exams', 'is_premium')) {
                $table->dropColumn('is_premium');
            }
            if (Schema::hasColumn('exams', 'is_active')) {
                $table->dropColumn('is_active');
            }
        });
    }
};
