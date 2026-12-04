<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('affiliate_user_engagements', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->uuid('promoter_id');
            $table->date('engagement_date');
            $table->integer('sessions')->default(0);
            $table->integer('page_views')->default(0);
            $table->integer('study_minutes')->default(0);
            $table->integer('exams_started')->default(0);
            $table->integer('exams_completed')->default(0);
            $table->integer('questions_answered')->default(0);
            $table->integer('videos_watched')->default(0);
            $table->boolean('return_visit')->default(false);
            $table->decimal('engagement_score', 8, 2)->default(0);
            $table->timestamps();

            $table->foreign('promoter_id')->references('id')->on('affiliate_promoters')->cascadeOnDelete();
            $table->unique(['user_id', 'engagement_date']);
            $table->index(['promoter_id', 'engagement_date']);
            $table->index('engagement_date');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('affiliate_user_engagements');
    }
};
