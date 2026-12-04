<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        // =============================================
        // 1. CREATE exam_modes TABLE
        // =============================================
        Schema::create('exam_modes', function (Blueprint $table) {
            $table->id();
            $table->string('name')->unique();       // study, test, gaming, real_state
            $table->string('description')->nullable();
            $table->timestamps();
        });

        // Seed default exam modes
        DB::table('exam_modes')->insert([
            ['name' => 'study',      'description' => 'Study mode — review questions with explanations',      'created_at' => now(), 'updated_at' => now()],
            ['name' => 'test',       'description' => 'Test mode — timed exam simulation',                    'created_at' => now(), 'updated_at' => now()],
            ['name' => 'gaming',     'description' => 'Gaming mode — competitive, time-pressured challenges', 'created_at' => now(), 'updated_at' => now()],
            ['name' => 'real_state', 'description' => 'Real state — official encrypted exam',                 'created_at' => now(), 'updated_at' => now()],
        ]);

        // =============================================
        // 2. ALTER exam_attempts: enum mode → FK exam_mode_id
        // =============================================
        Schema::table('exam_attempts', function (Blueprint $table) {
            $table->unsignedBigInteger('exam_mode_id')->nullable()->after('exam_id');
        });

        // Migrate existing mode enum values to FK IDs
        $modes = DB::table('exam_modes')->pluck('id', 'name');
        if ($modes->isNotEmpty()) {
            foreach ($modes as $name => $id) {
                DB::table('exam_attempts')
                    ->where('mode', $name)
                    ->update(['exam_mode_id' => $id]);
            }
            // Set any remaining nulls to 'study' as default
            DB::table('exam_attempts')
                ->whereNull('exam_mode_id')
                ->update(['exam_mode_id' => $modes['study'] ?? 1]);
        }

        // Now add the FK constraint and drop old enum
        Schema::table('exam_attempts', function (Blueprint $table) {
            $table->foreign('exam_mode_id')->references('id')->on('exam_modes')->nullOnDelete();
        });

        // Drop old mode enum column
        Schema::table('exam_attempts', function (Blueprint $table) {
            $table->dropColumn('mode');
        });

        // =============================================
        // 3. ALTER exams: drop deprecated columns
        // =============================================
        Schema::table('exams', function (Blueprint $table) {
            $columns = [];
            if (Schema::hasColumn('exams', 'points_per_question')) {
                $columns[] = 'points_per_question';
            }
            if (Schema::hasColumn('exams', 'is_daily_quiz')) {
                $columns[] = 'is_daily_quiz';
            }
            if (Schema::hasColumn('exams', 'quiz_date')) {
                $columns[] = 'quiz_date';
            }
            if (!empty($columns)) {
                $table->dropColumn($columns);
            }
        });

        // Ensure questions.points column exists (it should from a previous migration)
        if (!Schema::hasColumn('questions', 'points')) {
            Schema::table('questions', function (Blueprint $table) {
                $table->integer('points')->nullable()->default(1)->after('approved');
            });
        }

        // =============================================
        // 4. ALTER scholarships: drop deprecated columns
        // =============================================
        Schema::table('scholarships', function (Blueprint $table) {
            $columns = [];
            if (Schema::hasColumn('scholarships', 'funding_type')) {
                $columns[] = 'funding_type';
            }
            if (Schema::hasColumn('scholarships', 'is_fully_funded')) {
                $columns[] = 'is_fully_funded';
            }
            if (Schema::hasColumn('scholarships', 'max_applicants')) {
                $columns[] = 'max_applicants';
            }
            if (!empty($columns)) {
                $table->dropColumn($columns);
            }
        });

        // =============================================
        // 5. DROP deprecated tables
        // =============================================
        Schema::dropIfExists('telegram_campaigns');
        Schema::dropIfExists('feature_settings');
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // Restore feature_settings
        Schema::create('feature_settings', function (Blueprint $table) {
            $table->id();
            $table->string('feature_name')->unique();
            $table->string('description')->nullable();
            $table->enum('access_type', ['free', 'premium'])->default('premium');
            $table->decimal('price', 10, 2)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        // Restore telegram_campaigns
        Schema::create('telegram_campaigns', function (Blueprint $table) {
            $table->id();
            $table->string('campaign_name');
            $table->enum('campaign_type', ['announcement', 'promotional', 'reminder', 'notification', 'survey']);
            $table->enum('target_audience', ['all', 'students', 'teachers', 'admins', 'specific_roles', 'specific_users']);
            $table->text('message_content');
            $table->string('media_url')->nullable();
            $table->string('button_text', 50)->nullable();
            $table->string('button_url')->nullable();
            $table->timestamp('scheduled_at')->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->boolean('is_active')->default(false);
            $table->boolean('send_immediately')->default(false);
            $table->json('target_roles')->nullable();
            $table->json('target_specific_users')->nullable();
            $table->json('metadata')->nullable();
            $table->foreignId('created_by')->constrained('users')->cascadeOnDelete();
            $table->timestamps();
        });

        // Restore scholarships columns
        Schema::table('scholarships', function (Blueprint $table) {
            $table->string('funding_type')->nullable();
            $table->boolean('is_fully_funded')->nullable()->default(false);
            $table->integer('max_applicants')->nullable();
        });

        // Restore exams columns
        Schema::table('exams', function (Blueprint $table) {
            $table->integer('points_per_question')->nullable();
            $table->boolean('is_daily_quiz')->default(false);
            $table->date('quiz_date')->nullable();
        });

        // Restore exam_attempts mode column
        $isSqlite = Schema::getConnection()->getDriverName() === 'sqlite';
        Schema::table('exam_attempts', function (Blueprint $table) use ($isSqlite) {
            if (! $isSqlite) {
                $table->dropForeign(['exam_mode_id']);
            }
            $table->dropColumn('exam_mode_id');
            $table->enum('mode', ['study', 'test', 'gaming'])->default('study');
        });

        // Drop exam_modes
        Schema::dropIfExists('exam_modes');
    }
};
