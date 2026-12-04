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
        Schema::table('student_exam_preferences', function (Blueprint $table) {
            $table->unsignedBigInteger('department_id')->nullable()->after('category_id');
            $table->string('preferred_difficulty')->nullable()->after('department_id');
            $table->json('preferred_topics')->nullable()->after('preferred_difficulty');
            $table->integer('preferred_time_limit')->nullable()->after('preferred_topics');
            $table->json('notification_settings')->nullable()->after('preferred_time_limit');
            
            // Add foreign key constraint for department_id
            $table->foreign('department_id')->references('id')->on('departments')->onDelete('set null');
            
            // Add foreign key constraint for category_id if it doesn't exist
            $table->foreign('category_id')->references('id')->on('exam_categories')->onDelete('cascade');
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::table('student_exam_preferences', function (Blueprint $table) {
            $table->dropForeign(['department_id']);
            $table->dropForeign(['category_id']);
            $table->dropColumn([
                'department_id',
                'preferred_difficulty',
                'preferred_topics',
                'preferred_time_limit',
                'notification_settings'
            ]);
        });
    }
};
