<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The guest's 10-question budget is tracked as the SET of distinct
     * question ids it has already opened (across every exam), so a refresh
     * re-serves the same questions while a new exam consumes the same total
     * budget. `questions_used` keeps running as the row's counter/reporting
     * column and always equals count(seen).
     */
    public function up(): void
    {
        if (! Schema::hasTable('guest_usage')) {
            Schema::create('guest_usage', function (Blueprint $table) {
                $table->id();
                $table->string('guest_id')->unique();
                $table->integer('questions_used')->default(0);
                $table->json('seen_question_ids')->nullable();
                $table->timestamps();
            });

            return;
        }

        if (! Schema::hasColumn('guest_usage', 'seen_question_ids')) {
            Schema::table('guest_usage', function (Blueprint $table) {
                $table->json('seen_question_ids')->nullable();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('guest_usage') && Schema::hasColumn('guest_usage', 'seen_question_ids')) {
            Schema::table('guest_usage', function (Blueprint $table) {
                $table->dropColumn('seen_question_ids');
            });
        }
    }
};
