<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('blueprint_competencies')) {
            return;
        }

        Schema::create('blueprint_competencies', function (Blueprint $table) {
            $table->id();
            $table->foreignId('blueprint_area_id')->constrained('blueprint_areas')->cascadeOnDelete();
            $table->string('name');
            $table->text('description')->nullable();
            $table->integer('order_index')->default(0);
            $table->timestamps();

            $table->index('blueprint_area_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('blueprint_competencies');
    }
};
