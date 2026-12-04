<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Composite index on (role_id, dept_id) accelerates admin BI dashboard queries:
     *   SELECT dept_id, COUNT(*) FROM users
     *   WHERE EXISTS (SELECT 1 FROM roles WHERE roles.id = users.role_id AND roles.slug = 'student')
     *   GROUP BY dept_id ORDER BY COUNT(*) DESC
     *
     * Composite index on (role_id, university_id, created_at) accelerates:
     *   SELECT university_id, COUNT(*) FROM users
     *   WHERE EXISTS (SELECT 1 FROM roles WHERE roles.id = users.role_id AND roles.slug = 'student')
     *   GROUP BY university_id ORDER BY COUNT(*) DESC
     *
     * Without these composites, MySQL does a full index scan on role_id alone
     * even when only grouping by dept_id or university_id.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            // Use department_id instead of dept_id (dept_id migration failed, department_id exists)
            $table->index(['role_id', 'department_id'], 'users_role_dept_index');
            $table->index(['role_id', 'university_id', 'created_at'], 'users_role_university_created_index');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropIndex('users_role_dept_index');
            $table->dropIndex('users_role_university_created_index');
        });
    }
};
