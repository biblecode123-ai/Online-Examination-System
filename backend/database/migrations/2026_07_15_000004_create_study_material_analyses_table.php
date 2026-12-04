<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('study_material_analyses', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('study_material_id');
            $table->unsignedBigInteger('user_id');
            $table->text('summary')->nullable();
            $table->json('concepts')->nullable();
            $table->json('learning_objectives')->nullable();
            $table->json('flashcards')->nullable();
            $table->json('key_terms')->nullable();
            $table->json('metadata')->nullable();
            $table->timestamps();

            $table->index('study_material_id');
            $table->index('user_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('study_material_analyses');
    }
};
