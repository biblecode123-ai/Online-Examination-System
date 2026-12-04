<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Add admin visibility controls to exams table
     * 
     * This migration allows administrators to control which exams and questions
     * are visible to students through the public API
     */
    public function up(): void
    {
        Schema::table('exams', function (Blueprint $table) {
            // Add visibility controls
            $table->boolean('is_public')->default(true);
            $table->boolean('is_featured')->default(false);
            $table->boolean('show_in_public_list')->default(true);
            $table->boolean('allow_student_access_without_login')->default(false);
            $table->boolean('require_admin_approval_for_public')->default(false);
            
            // Add indexes for performance
            $table->index(['is_public', 'is_featured']);
            $table->index('show_in_public_list');
            $table->index('allow_student_access_without_login');
        });
    }

    /**
     * Reverse the migrations
     */
    public function down(): void
    {
        Schema::table('exams', function (Blueprint $table) {
            $table->dropColumn([
                'is_public',
                'is_featured',
                'show_in_public_list',
                'allow_student_access_without_login',
                'require_admin_approval_for_public',
            ]);
            
            $table->dropIndex(['is_public', 'is_featured']);
            $table->dropIndex('show_in_public_list');
            $table->dropIndex('allow_student_access_without_login');
        });
    }
};
