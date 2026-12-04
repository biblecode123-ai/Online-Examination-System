<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up()
    {
        Schema::table('exams', function (Blueprint $table) {
            if (Schema::hasColumn('exams', 'points_per_question')) {
                $table->dropColumn('points_per_question');
            }
            $table->text('description')->nullable()->change();
            $table->string('password')->nullable()->change();
            $table->integer('total_time')->nullable()->change();
        });
    }

    public function down()
    {
        Schema::table('exams', function (Blueprint $table) {
            $table->integer('points_per_question')->nullable()->after('passing_percentage');
            $table->text('description')->change();
            $table->string('password')->change();
            $table->integer('total_time')->change();
        });
    }
};
