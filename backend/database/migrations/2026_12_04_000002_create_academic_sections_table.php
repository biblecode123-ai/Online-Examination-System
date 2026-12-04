<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('academic_sections')) {
            return;
        }

        Schema::create('academic_sections', function (Blueprint $table) {
            $table->id();
            $table->foreignId('academic_level_id')->constrained('academic_levels')->cascadeOnDelete();
            $table->string('name');
            $table->unsignedInteger('capacity')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['academic_level_id', 'name'], 'academic_sections_level_name_unique');
            $table->index(['academic_level_id', 'is_active']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('academic_sections');
    }
};
