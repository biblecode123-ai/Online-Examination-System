<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('exams')) {
            return;
        }
        if (Schema::hasColumn('exams', 'academic_assignment')) {
            return;
        }

        Schema::table('exams', function (Blueprint $table) {
            $table->json('academic_assignment')->nullable()->after('department_id');
        });
    }

    public function down(): void
    {
        if (Schema::hasTable('exams') && Schema::hasColumn('exams', 'academic_assignment')) {
            Schema::table('exams', function (Blueprint $table) {
                $table->dropColumn('academic_assignment');
            });
        }
    }
};
