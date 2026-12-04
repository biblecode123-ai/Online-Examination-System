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
    public function up()
    {
        Schema::table('exam_categories', function (Blueprint $table) {
            if (!Schema::hasColumn('exam_categories', 'slug')) {
                $table->string('slug')->nullable()->after('name');
            }
            if (!Schema::hasColumn('exam_categories', 'is_active')) {
                $table->boolean('is_active')->default(true)->after('description');
            }
            if (!Schema::hasColumn('exam_categories', 'is_real_exam')) {
                $table->boolean('is_real_exam')->default(false)->after('is_active');
            }
            if (!Schema::hasColumn('exam_categories', 'encrypted_name')) {
                $table->text('encrypted_name')->nullable()->after('name');
            }
            if (!Schema::hasColumn('exam_categories', 'encrypted_description')) {
                $table->text('encrypted_description')->nullable()->after('description');
            }
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::table('exam_categories', function (Blueprint $table) {
            $table->dropColumn(['slug', 'is_active', 'is_real_exam', 'encrypted_name', 'encrypted_description']);
        });
    }
};
