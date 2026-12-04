<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('sub_topics')) {
            return;
        }
        Schema::create('sub_topics', function (Blueprint $table) {
            $table->id();
            $table->foreignId('topic_id')->constrained()->cascadeOnDelete();
            $table->string('title');
            $table->text('content')->nullable();
            $table->integer('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->boolean('has_visualization')->default(false);
            $table->string('visualization_type')->nullable();
            $table->json('visualization_config')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index('topic_id');
            $table->index('has_visualization');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sub_topics');
    }
};
