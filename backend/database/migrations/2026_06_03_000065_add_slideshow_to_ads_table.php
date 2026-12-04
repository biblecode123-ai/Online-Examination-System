<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        // Add slideshow fields to ads table
        Schema::table('ads', function (Blueprint $table) {
            if (!Schema::hasColumn('ads', 'is_active')) {
                $table->boolean('is_active')->default(true)->after('created_by');
            }
            $table->integer('slideshow_timer')->default(5000)->after('is_active'); // Timer in milliseconds
            $table->boolean('is_slideshow')->default(false)->after('slideshow_timer');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('ads', function (Blueprint $table) {
            $table->dropColumn('slideshow_timer');
            $table->dropColumn('is_slideshow');
        });
    }
};
