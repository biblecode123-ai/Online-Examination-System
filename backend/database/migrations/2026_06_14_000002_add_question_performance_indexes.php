<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('questions', function (Blueprint $table) {
            $table->index('sub_topic_id');
            $table->index('domain');
            $table->index('difficulty');
            $table->index('question_type');
        });
    }

    public function down(): void
    {
        Schema::table('questions', function (Blueprint $table) {
            $table->dropIndex(['sub_topic_id']);
            $table->dropIndex(['domain']);
            $table->dropIndex(['difficulty']);
            $table->dropIndex(['question_type']);
        });
    }
};
