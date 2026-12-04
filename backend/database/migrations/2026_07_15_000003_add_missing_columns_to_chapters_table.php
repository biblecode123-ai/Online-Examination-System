<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('chapters', function (Blueprint $table) {
            if (!Schema::hasColumn('chapters', 'deleted_at')) {
                $table->softDeletes();
            }
            if (!Schema::hasColumn('chapters', 'title')) {
                $table->string('title')->nullable()->after('course_id');
            }
            if (!Schema::hasColumn('chapters', 'description')) {
                $table->text('description')->nullable()->after('title');
            }
            if (!Schema::hasColumn('chapters', 'sort_order')) {
                $table->integer('sort_order')->default(0)->after('description');
            }
            if (!Schema::hasColumn('chapters', 'is_active')) {
                $table->boolean('is_active')->default(true)->after('sort_order');
            }
        });
    }

    public function down(): void
    {
        Schema::table('chapters', function (Blueprint $table) {
            $table->dropColumn(['deleted_at', 'title', 'description', 'sort_order', 'is_active']);
        });
    }
};
