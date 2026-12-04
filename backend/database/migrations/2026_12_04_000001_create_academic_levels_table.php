<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('academic_levels')) {
            return;
        }

        Schema::create('academic_levels', function (Blueprint $table) {
            $table->id();
            $table->foreignId('department_id')->nullable()->constrained('departments')->nullOnDelete();
            $table->string('name');
            $table->string('level_type', 50)->default('academic_level'); // academic_level | grade | none
            $table->string('program_type', 50)->nullable(); // university | school | exam_prep
            $table->unsignedInteger('display_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();

            $table->index(['department_id', 'is_active']);
            $table->index(['display_order']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('academic_levels');
    }
};
