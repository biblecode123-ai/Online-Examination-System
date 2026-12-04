<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('blueprint_areas')) {
            return;
        }

        Schema::create('blueprint_areas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('blueprint_id')->constrained('blueprints')->cascadeOnDelete();
            $table->string('name');
            $table->text('description')->nullable();
            $table->decimal('weight_percentage', 5, 2)->default(0);
            $table->integer('order_index')->default(0);
            $table->timestamps();

            $table->index('blueprint_id');
            $table->index('order_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('blueprint_areas');
    }
};
