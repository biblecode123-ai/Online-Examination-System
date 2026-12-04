<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('questions', function (Blueprint $table) {
            // Primary curriculum anchor - nullable for backward compatibility
            $table->foreignId('sub_topic_id')->nullable()->after('topic_id')->constrained('sub_topics')->nullOnDelete();
            
            // Learning domain
            $table->enum('domain', ['cognitive', 'affective', 'psychomotor'])->nullable()->after('question_type');
            
            // Admin-controlled difficulty (replaces calculated difficulty_level)
            $table->enum('difficulty', ['easy', 'medium', 'hard'])->nullable()->after('domain');
            
            // Update question_type enum to match new values
            // Note: We need to modify the existing enum, not drop and recreate
            // This requires raw SQL for MySQL
        });
        
        // Use raw SQL to modify the enum
        DB::statement("ALTER TABLE questions MODIFY COLUMN question_type ENUM('mcq', 'multiple_choice', 'true_false', 'short_answer', 'essay', 'matching')");
    }

    public function down(): void
    {
        Schema::table('questions', function (Blueprint $table) {
            $table->dropForeign(['sub_topic_id']);
            $table->dropColumn(['sub_topic_id', 'domain', 'difficulty']);
        });
        
        // Revert question_type enum
        DB::statement("ALTER TABLE questions MODIFY COLUMN question_type ENUM('multiple_choice', 'true_false', 'essay', 'blank', 'matching')");
    }
};
