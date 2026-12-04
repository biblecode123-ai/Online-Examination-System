<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::dropIfExists('blueprint_question');
        Schema::dropIfExists('blueprint_competencies');
        Schema::dropIfExists('blueprint_areas');
        Schema::dropIfExists('blueprint_items');

        Schema::table('blueprints', function (Blueprint $table) {
            $table->dropColumn(['name', 'description', 'status']);
        });

        Schema::table('blueprints', function (Blueprint $table) {
            $table->foreignId('department_id')->nullable()->change();
            $table->string('academic_year_ec')->after('department_id');
            $table->string('published_date')->nullable()->after('academic_year_ec');
            $table->text('compiled_by')->nullable()->after('published_date');
        });

        Schema::create('blueprint_themes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('blueprint_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->decimal('theme_share_percentage', 5, 2)->default(0);
            $table->timestamps();
        });

        Schema::create('blueprint_courses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('blueprint_theme_id')->constrained()->cascadeOnDelete();
            $table->foreignId('course_id')->constrained()->cascadeOnDelete();
            $table->decimal('weight_percentage', 5, 2)->default(0);
            $table->timestamps();
        });

        Schema::create('blueprint_item_distributions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('blueprint_course_id')->constrained()->cascadeOnDelete();
            $table->integer('cognitive_items')->default(0);
            $table->integer('attitude_items')->default(0);
            $table->integer('psychomotor_items')->default(0);
            $table->integer('total_items')->default(0);
            $table->timestamps();
        });

        Schema::create('blueprint_outcomes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('blueprint_course_id')->constrained()->cascadeOnDelete();
            $table->foreignId('chapter_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('topic_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('subtopic_id')->nullable()->constrained('sub_topics')->nullOnDelete();
            $table->text('objective_statement');
            $table->decimal('outcome_share_percentage', 5, 2)->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('blueprint_outcomes');
        Schema::dropIfExists('blueprint_item_distributions');
        Schema::dropIfExists('blueprint_courses');
        Schema::dropIfExists('blueprint_themes');

        Schema::table('blueprints', function (Blueprint $table) {
            $table->dropColumn(['academic_year_ec', 'published_date', 'compiled_by']);
        });

        Schema::table('blueprints', function (Blueprint $table) {
            $table->string('name');
            $table->text('description')->nullable();
            $table->enum('status', ['active', 'inactive'])->default('active');
            $table->foreignId('department_id')->constrained()->cascadeOnDelete()->change();
        });

        Schema::create('blueprint_areas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('blueprint_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->text('description')->nullable();
            $table->decimal('weight_percentage', 5, 2)->default(0);
            $table->integer('order_index')->default(0);
            $table->timestamps();
        });

        Schema::create('blueprint_competencies', function (Blueprint $table) {
            $table->id();
            $table->foreignId('blueprint_area_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->text('description')->nullable();
            $table->integer('order_index')->default(0);
            $table->timestamps();
        });

        Schema::create('blueprint_question', function (Blueprint $table) {
            $table->id();
            $table->foreignId('question_id')->constrained()->cascadeOnDelete();
            $table->foreignId('blueprint_area_id')->constrained()->cascadeOnDelete();
            $table->foreignId('competency_id')->nullable()->constrained('blueprint_competencies')->nullOnDelete();
            $table->decimal('weight', 5, 2)->default(1.00);
            $table->timestamps();
            $table->unique(['question_id', 'blueprint_area_id']);
        });

        Schema::create('blueprint_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('blueprint_id')->constrained()->cascadeOnDelete();
            $table->foreignId('course_id')->constrained()->cascadeOnDelete();
            $table->foreignId('chapter_id')->constrained()->cascadeOnDelete();
            $table->integer('question_count');
            $table->enum('learning_domain', ['cognitive', 'affective', 'psychomotor']);
            $table->decimal('weight_percentage', 5, 2)->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->index(['blueprint_id', 'course_id', 'chapter_id']);
        });
    }
};
