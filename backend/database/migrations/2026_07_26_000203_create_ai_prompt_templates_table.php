<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ai_prompt_templates', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('feature');
            $table->string('title');
            $table->text('system_prompt')->nullable();
            $table->text('user_prompt')->nullable();
            $table->json('variables')->nullable();
            $table->integer('version')->default(1);
            $table->boolean('enabled')->default(true);
            $table->timestamps();

            $table->index('feature');
            $table->index(['feature', 'version']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_prompt_templates');
    }
};
