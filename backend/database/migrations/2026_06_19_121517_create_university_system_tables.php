<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('universities', function (Blueprint $table) {
            $table->id();
            $table->string('name_am');
            $table->string('name_en');
            $table->enum('institution_type', ['Public', 'Private']);
            $table->integer('generation')->nullable();
            $table->integer('distance_from_aa_km');
            $table->text('weather_description');
            $table->text('cafe_quality_info');
            $table->text('restroom_condition')->nullable();
            $table->text('utilities_status');
            $table->enum('cost_of_living_index', ['Low', 'Medium', 'High']);
            $table->string('official_website')->nullable();
            $table->text('general_notes')->nullable();
            $table->timestamps();
        });

        Schema::create('campuses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('university_id')->constrained()->cascadeOnDelete();
            $table->string('campus_name');
            $table->string('city');
            $table->text('departments_summary')->nullable();
            $table->timestamps();
        });

        Schema::create('travel_routes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('university_id')->constrained()->cascadeOnDelete();
            $table->enum('primary_transport', ['Bus', 'Flight', 'Both']);
            $table->string('aa_departure_terminal')->nullable();
            $table->json('major_transit_cities')->nullable();
            $table->string('estimated_duration')->nullable();
            $table->timestamps();
        });

        Schema::create('social_media_handles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('university_id')->constrained()->cascadeOnDelete();
            $table->enum('platform_name', ['Telegram', 'Facebook', 'TikTok', 'YouTube', 'X']);
            $table->string('handle_url');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('social_media_handles');
        Schema::dropIfExists('travel_routes');
        Schema::dropIfExists('campuses');
        Schema::dropIfExists('universities');
    }
};
