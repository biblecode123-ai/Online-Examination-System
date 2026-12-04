<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sub_topics', function (Blueprint $table) {
            if (!Schema::hasColumn('sub_topics', 'title')) {
                $table->string('title')->nullable()->after('topic_id');
            }
            if (!Schema::hasColumn('sub_topics', 'content')) {
                $table->text('content')->nullable()->after('title');
            }
            if (!Schema::hasColumn('sub_topics', 'sort_order')) {
                $table->integer('sort_order')->default(0)->after('content');
            }
            if (!Schema::hasColumn('sub_topics', 'is_active')) {
                $table->boolean('is_active')->default(true)->after('sort_order');
            }
            if (!Schema::hasColumn('sub_topics', 'has_visualization')) {
                $table->boolean('has_visualization')->default(false)->after('is_active');
            }
            if (!Schema::hasColumn('sub_topics', 'visualization_type')) {
                $table->string('visualization_type')->nullable()->after('has_visualization');
            }
            if (!Schema::hasColumn('sub_topics', 'visualization_config')) {
                $table->json('visualization_config')->nullable()->after('visualization_type');
            }
            if (!Schema::hasColumn('sub_topics', 'deleted_at')) {
                $table->softDeletes();
            }
        });
    }

    public function down(): void
    {
        Schema::table('sub_topics', function (Blueprint $table) {
            $table->dropColumn([
                'title', 'content', 'sort_order', 'is_active',
                'has_visualization', 'visualization_type', 'visualization_config',
            ]);
        });
    }
};
