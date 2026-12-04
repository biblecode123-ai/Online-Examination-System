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
        Schema::create('exam_sections', function (Blueprint $table) {
            $table->id();
            $table->foreignId('exam_id')->constrained('exams')->cascadeOnDelete();
            $table->enum('heading_style', ['part', 'section', 'custom'])->default('section');
            $table->enum('numbering_style', ['roman', 'arabic', 'none'])->default('arabic');
            $table->string('title');
            $table->text('instructions')->nullable();
            $table->enum('shared_material_type', ['none', 'passage', 'scenario', 'table', 'diagram', 'other'])->default('none');
            $table->text('shared_material_content')->nullable();
            $table->json('media_references')->nullable();
            $table->integer('order')->default(0);
            $table->timestamps();
            $table->softDeletes();

            // Index for ordering sections within an exam
            $table->index(['exam_id', 'order']);
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::dropIfExists('exam_sections');
    }
};
