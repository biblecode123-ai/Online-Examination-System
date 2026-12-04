<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('university_review_helpful')) {
            Schema::create('university_review_helpful', function (Blueprint $table) {
                $table->id();
                $table->foreignId('review_id')->constrained('university_reviews')->cascadeOnDelete();
                $table->foreignId('user_id')->constrained()->cascadeOnDelete();
                $table->timestamps();

                $table->unique(['review_id', 'user_id']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('university_review_helpful');
    }
};
