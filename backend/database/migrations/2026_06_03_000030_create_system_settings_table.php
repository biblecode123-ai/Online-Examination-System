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
        Schema::create('system_settings', function (Blueprint $table) {
            $table->id();
            $table->string('setting_key')->unique();
            $table->text('setting_value')->nullable();
            $table->string('description')->nullable();
            $table->timestamps();
        });

        // Insert default settings
        \DB::table('system_settings')->insert([
            [
                'setting_key' => 'guest_question_limit',
                'setting_value' => '5',
                'description' => 'Maximum number of questions guest users can access per exam',
            ],
            [
                'setting_key' => 'non_premium_question_limit',
                'setting_value' => '10',
                'description' => 'Maximum number of questions non-premium users can access per exam',
            ],
            [
                'setting_key' => 'guest_exam_limit_per_day',
                'setting_value' => '3',
                'description' => 'Maximum number of exams guest users can attempt per day',
            ],
            [
                'setting_key' => 'non_premium_exam_limit_per_day',
                'setting_value' => '5',
                'description' => 'Maximum number of exams non-premium users can attempt per day',
            ],
        ]);
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::dropIfExists('system_settings');
    }
};
