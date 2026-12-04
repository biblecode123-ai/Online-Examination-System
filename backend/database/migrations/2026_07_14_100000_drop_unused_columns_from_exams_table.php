<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('exams', function (Blueprint $table) {
            $columnsToDrop = [
                'is_real_exam',
                'encrypted_title',
                'encrypted_description',
                'is_public',
                'is_featured',
                'show_in_public_list',
                'allow_student_access_without_login',
                'require_admin_approval_for_public',
            ];

            foreach ($columnsToDrop as $column) {
                if (Schema::hasColumn('exams', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }

    public function down(): void
    {
        Schema::table('exams', function (Blueprint $table) {
            $table->boolean('is_real_exam')->default(false)->after('password');
            $table->string('encrypted_title', 191)->nullable()->after('is_real_exam');
            $table->text('encrypted_description')->nullable()->after('encrypted_title');
            $table->boolean('is_public')->default(true);
            $table->boolean('is_featured')->default(false);
            $table->boolean('show_in_public_list')->default(true);
            $table->boolean('allow_student_access_without_login')->default(false);
            $table->boolean('require_admin_approval_for_public')->default(false);
        });
    }
};
