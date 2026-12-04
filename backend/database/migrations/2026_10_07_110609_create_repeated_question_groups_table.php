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
        Schema::create('repeated_question_groups', function (Blueprint $table) {
            $table->id();
            $table->foreignId('reference_question_id')->constrained('questions')->onDelete('cascade');
            $table->unsignedInteger('department_id')->nullable();
            $table->string('similarity_type'); // EXACT_REPEAT, SEMANTIC_REPEAT
            $table->decimal('confidence_score', 5, 4);
            $table->string('status')->default('pending'); // pending, confirmed, rejected
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::dropIfExists('repeated_question_groups');
    }
};
