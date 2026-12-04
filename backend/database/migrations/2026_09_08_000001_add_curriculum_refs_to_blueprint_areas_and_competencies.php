<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint as SchemaBlueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Blueprint areas/competencies referenced curriculum only as free-text names
 * (the CMS stored course/chapter IDs in `name`), which duplicated the
 * registered curriculum instead of referencing it. This adds real FK
 * references alongside the display name, plus the is_active status the CMS
 * publish flow already writes.
 *
 * Existing rows keep their name; the new FK columns start NULL and are not
 * force-migrated — names cannot be matched to curriculum IDs safely in SQL.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('blueprint_areas')) {
            Schema::table('blueprint_areas', function (SchemaBlueprint $table) {
                if (! Schema::hasColumn('blueprint_areas', 'course_id')) {
                    // NullOnDelete: an area row survives course deletion as an
                    // unlinked draft rather than cascading away silently.
                    $table->foreignId('course_id')->nullable()->constrained('courses')->nullOnDelete();
                }
                if (! Schema::hasColumn('blueprint_areas', 'is_active')) {
                    $table->boolean('is_active')->default(true);
                }
            });
        }

        if (Schema::hasTable('blueprint_competencies')) {
            Schema::table('blueprint_competencies', function (SchemaBlueprint $table) {
                if (! Schema::hasColumn('blueprint_competencies', 'chapter_id')) {
                    $table->foreignId('chapter_id')->nullable()->constrained('chapters')->nullOnDelete();
                }
                if (! Schema::hasColumn('blueprint_competencies', 'topic_id')) {
                    $table->foreignId('topic_id')->nullable()->constrained('topics')->nullOnDelete();
                }
                if (! Schema::hasColumn('blueprint_competencies', 'sub_topic_id')) {
                    $table->foreignId('sub_topic_id')->nullable()->constrained('sub_topics')->nullOnDelete();
                }
                if (! Schema::hasColumn('blueprint_competencies', 'question_count')) {
                    // CMS already sends question_count on competency payloads.
                    $table->unsignedInteger('question_count')->default(0);
                }
                if (! Schema::hasColumn('blueprint_competencies', 'learning_domain')) {
                    $table->string('learning_domain')->nullable();
                }
            });
        }

        if (Schema::hasTable('blueprints') && ! Schema::hasColumn('blueprints', 'is_active')) {
            Schema::table('blueprints', function (SchemaBlueprint $table) {
                $table->boolean('is_active')->default(true);
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('blueprint_competencies')) {
            Schema::table('blueprint_competencies', function (SchemaBlueprint $table) {
                foreach (['sub_topic_id', 'topic_id', 'chapter_id'] as $col) {
                    if (Schema::hasColumn('blueprint_competencies', $col)) {
                        $table->dropConstrainedForeignId($col);
                    }
                }
                foreach (['question_count', 'learning_domain'] as $col) {
                    if (Schema::hasColumn('blueprint_competencies', $col)) {
                        $table->dropColumn($col);
                    }
                }
            });
        }

        if (Schema::hasTable('blueprint_areas')) {
            Schema::table('blueprint_areas', function (SchemaBlueprint $table) {
                if (Schema::hasColumn('blueprint_areas', 'course_id')) {
                    $table->dropConstrainedForeignId('course_id');
                }
                if (Schema::hasColumn('blueprint_areas', 'is_active')) {
                    $table->dropColumn('is_active');
                }
            });
        }

        if (Schema::hasTable('blueprints') && Schema::hasColumn('blueprints', 'is_active')) {
            Schema::table('blueprints', function (SchemaBlueprint $table) {
                $table->dropColumn('is_active');
            });
        }
    }
};
