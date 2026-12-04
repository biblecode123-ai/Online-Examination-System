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
        Schema::table('question_options', function (Blueprint $table) {
            if (!Schema::hasColumn('question_options', 'deleted_at')) {
                $table->softDeletes();
            }
        });

        Schema::table('question_images', function (Blueprint $table) {
            if (!Schema::hasColumn('question_images', 'deleted_at')) {
                $table->softDeletes();
            }
        });

        Schema::table('essay_answers', function (Blueprint $table) {
            if (!Schema::hasColumn('essay_answers', 'deleted_at')) {
                $table->softDeletes();
            }
        });

        Schema::table('blank_answers', function (Blueprint $table) {
            if (!Schema::hasColumn('blank_answers', 'deleted_at')) {
                $table->softDeletes();
            }
        });

        Schema::table('matching_pairs', function (Blueprint $table) {
            if (!Schema::hasColumn('matching_pairs', 'deleted_at')) {
                $table->softDeletes();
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
        Schema::table('question_options', function (Blueprint $table) {
            if (Schema::hasColumn('question_options', 'deleted_at')) {
                $table->dropSoftDeletes();
            }
        });

        Schema::table('question_images', function (Blueprint $table) {
            if (Schema::hasColumn('question_images', 'deleted_at')) {
                $table->dropSoftDeletes();
            }
        });

        Schema::table('essay_answers', function (Blueprint $table) {
            if (Schema::hasColumn('essay_answers', 'deleted_at')) {
                $table->dropSoftDeletes();
            }
        });

        Schema::table('blank_answers', function (Blueprint $table) {
            if (Schema::hasColumn('blank_answers', 'deleted_at')) {
                $table->dropSoftDeletes();
            }
        });

        Schema::table('matching_pairs', function (Blueprint $table) {
            if (Schema::hasColumn('matching_pairs', 'deleted_at')) {
                $table->dropSoftDeletes();
            }
        });
    }
};
