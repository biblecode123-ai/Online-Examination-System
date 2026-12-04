<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('blueprint_courses', function (Blueprint $table) {
            $table->text('general_objective')->nullable()->after('weight_percentage');
            $table->json('specific_objectives')->nullable()->after('general_objective');
            $table->integer('credit_hours')->default(3)->after('specific_objectives');
        });
    }

    public function down(): void
    {
        Schema::table('blueprint_courses', function (Blueprint $table) {
            $table->dropColumn(['general_objective', 'specific_objectives', 'credit_hours']);
        });
    }
};
