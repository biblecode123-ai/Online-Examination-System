<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('campuses')) {
            Schema::create('campuses', function (Blueprint $table) {
                $table->id();
                $table->foreignId('university_id')->constrained('universities')->cascadeOnDelete();
                $table->string('campus_name');
                $table->string('city')->nullable();
                $table->text('departments_summary')->nullable();
                $table->timestamps();
                $table->softDeletes();
            });
        }

        if (!Schema::hasTable('travel_routes')) {
            Schema::create('travel_routes', function (Blueprint $table) {
                $table->id();
                $table->foreignId('university_id')->constrained('universities')->cascadeOnDelete();
                $table->string('primary_transport')->nullable();
                $table->string('aa_departure_terminal')->nullable();
                $table->json('major_transit_cities')->nullable();
                $table->string('estimated_duration')->nullable();
                $table->timestamps();
                $table->softDeletes();
            });
        }

        if (!Schema::hasTable('social_media_handles')) {
            Schema::create('social_media_handles', function (Blueprint $table) {
                $table->id();
                $table->foreignId('university_id')->constrained('universities')->cascadeOnDelete();
                $table->string('platform_name');
                $table->string('handle_url')->nullable();
                $table->timestamps();
                $table->softDeletes();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('social_media_handles');
        Schema::dropIfExists('travel_routes');
        Schema::dropIfExists('campuses');
    }
};
