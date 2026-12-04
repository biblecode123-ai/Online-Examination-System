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
        Schema::table('question_images', function (Blueprint $table) {
            $table->timestamp('updated_at')->nullable()->after('created_at');
        });

        Schema::table('question_images', function (Blueprint $table) {
            $table->foreign('question_id')->references('id')->on('questions')->cascadeOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        $isSqlite = Schema::getConnection()->getDriverName() === 'sqlite';
        Schema::table('question_images', function (Blueprint $table) use ($isSqlite) {
            if (! $isSqlite) {
                $table->dropForeign(['question_id']);
            }
        });

        Schema::table('question_images', function (Blueprint $table) {
            $table->dropColumn('updated_at');
        });
    }
};
