<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('question_settings', function (Blueprint $table) {
            $table->id();
            $table->integer('easy_threshold_percentage')->default(70);
            $table->integer('medium_threshold_percentage')->default(40);
            $table->boolean('auto_suggest_difficulty')->default(false);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('question_settings');
    }
};
