<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Contracts\Encryption\DecryptException;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        // 1. Add is_real_exam column to exams table
        Schema::table('exams', function (Blueprint $table) {
            if (!Schema::hasColumn('exams', 'is_real_exam')) {
                $table->boolean('is_real_exam')->default(false)->after('password');
            }
            if (!Schema::hasColumn('exams', 'encrypted_title')) {
                $table->string('encrypted_title', 191)->nullable()->after('is_real_exam');
            }
            if (!Schema::hasColumn('exams', 'encrypted_description')) {
                $table->text('encrypted_description')->nullable()->after('encrypted_title');
            }
        });

        // 2. Encrypt existing real exams
        DB::table('exams')
            ->where('is_real_exam', true)
            ->orderBy('id')
            ->chunk(500, function ($exams) {
                // Check if already encrypted
                if (!str_starts_with($exams->exam_title, 'eyJ')) {
                    DB::table('exams')->where('id', $exams->id)->update([
                        'exam_title' => Crypt::encryptString($exams->exam_title),
                        'description' => $exams->description ? Crypt::encryptString($exams->description) : null,
                    ]);
                }
            });

        // 3. Encrypt exam questions
        DB::table('questions')
            ->whereExists(function ($query) {
                $query->select(DB::raw(1))
                    ->from('exams')
                    ->whereColumn('exams.id', 'questions.exam_id')
                    ->where('exams.is_real_exam', true);
            })
            ->orderBy('id')
            ->chunk(500, function ($questions) {
                // Check if already encrypted
                if (!str_starts_with($questions->question_text, 'eyJ')) {
                    DB::table('questions')->where('id', $questions->id)->update([
                        'question_text' => Crypt::encryptString($questions->question_text),
                        'answer' => $questions->answer ? Crypt::encryptString($questions->answer) : null,
                        'explanation' => $questions->explanation ? Crypt::encryptString($questions->explanation) : null,
                    ]);
                }
            });

        // 4. Encrypt question options
        DB::table('question_options')
            ->whereExists(function ($query) {
                $query->select(DB::raw(1))
                    ->from('questions')
                    ->join('exams', 'exams.id', '=', 'questions.exam_id')
                    ->whereColumn('questions.id', 'question_options.question_id')
                    ->where('exams.is_real_exam', true);
            })
            ->orderBy('id')
            ->chunk(500, function ($options) {
                // Check if already encrypted
                if (!str_starts_with($options->option_text, 'eyJ')) {
                    DB::table('question_options')->where('id', $options->id)->update([
                        'option_text' => Crypt::encryptString($options->option_text),
                    ]);
                }
            });

        // 5. Create indexes for encrypted columns
        Schema::table('exams', function (Blueprint $table) {
            $table->index(['is_real_exam']);
        });

        $isMysql = DB::connection()->getDriverName() === 'mysql';

        if ($isMysql) {
            // MySQL: prefix-length index keeps utf8mb4 long-text columns indexable
            DB::statement('ALTER TABLE exams ADD INDEX exams_encrypted_title_index (encrypted_title(191))');
            DB::statement('ALTER TABLE questions ADD INDEX questions_question_text_index (question_text(191))');
            DB::statement('ALTER TABLE question_options ADD INDEX question_options_option_text_index (option_text(191))');
        } else {
            // Other drivers index full columns natively
            Schema::table('exams', function (Blueprint $table) {
                $table->index(['encrypted_title'], 'exams_encrypted_title_index');
            });
            Schema::table('questions', function (Blueprint $table) {
                $table->index(['question_text'], 'questions_question_text_index');
            });
            Schema::table('question_options', function (Blueprint $table) {
                $table->index(['option_text'], 'question_options_option_text_index');
            });
        }
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        // 1. Remove indexes
        Schema::table('exams', function (Blueprint $table) {
            $table->dropIndex(['is_real_exam']);
        });

        if (DB::connection()->getDriverName() === 'mysql') {
            DB::statement('ALTER TABLE exams DROP INDEX exams_encrypted_title_index');
            DB::statement('ALTER TABLE questions DROP INDEX questions_question_text_index');
            DB::statement('ALTER TABLE question_options DROP INDEX question_options_option_text_index');
        } else {
            Schema::table('exams', function (Blueprint $table) {
                $table->dropIndex(['exams_encrypted_title_index']);
            });
            Schema::table('questions', function (Blueprint $table) {
                $table->dropIndex(['questions_question_text_index']);
            });
            Schema::table('question_options', function (Blueprint $table) {
                $table->dropIndex(['question_options_option_text_index']);
            });
        }

        // 2. Remove new columns
        Schema::table('exams', function (Blueprint $table) {
            $columnsToRemove = ['encrypted_title', 'encrypted_description', 'is_real_exam'];
            foreach ($columnsToRemove as $column) {
                if (Schema::hasColumn('exams', $column)) {
                    $table->dropColumn($column);
                }
            }
        });

        Schema::table('questions', function (Blueprint $table) {
            $table->dropColumn(['question_text', 'answer', 'explanation']);
        });

        Schema::table('question_options', function (Blueprint $table) {
            $table->dropColumn(['option_text']);
        });

        // 3. Decrypt real exams (restore original values)
        DB::table('exams')
            ->where('is_real_exam', true)
            ->orderBy('id')
            ->chunk(500, function ($exams) {
                foreach ($exams as $exam) {
                    if (str_starts_with($exam->exam_title, 'eyJ')) {
                        try {
                            DB::table('exams')->where('id', $exam->id)->update([
                                'exam_title' => Crypt::decryptString($exam->exam_title),
                                'description' => $exam->description ? Crypt::decryptString($exam->description) : null,
                            ]);
                        } catch (DecryptException $e) {
                            // If decryption fails, keep encrypted and log error
                            \Log::error('Failed to decrypt exam during rollback', [
                                'exam_id' => $exam->id,
                                'error' => $e->getMessage()
                            ]);
                        }
                    }
                }
            });

        // 4. Decrypt exam questions (restore original values)
        DB::table('questions')
            ->whereExists(function ($query) {
                $query->select(DB::raw(1))
                      ->from('exams')
                      ->whereColumn('exams.id', 'questions.exam_id')
                      ->where('exams.is_real_exam', true);
            })
            ->orderBy('id')
            ->chunk(500, function ($questions) {
                // Check if already encrypted
                if (!str_starts_with($questions->question_text, 'eyJ')) {
                    try {
                        DB::table('questions')->where('id', $questions->id)->update([
                            'question_text' => Crypt::decryptString($questions->question_text),
                            'answer' => $questions->answer ? Crypt::decryptString($questions->answer) : null,
                            'explanation' => $questions->explanation ? Crypt::decryptString($questions->explanation) : null,
                        ]);
                    } catch (DecryptException $e) {
                        // If decryption fails, keep encrypted and log error
                        \Log::error('Failed to decrypt question during rollback', [
                            'question_id' => $questions->id,
                            'error' => $e->getMessage()
                        ]);
                    }
                }
            });

        // 5. Decrypt question options (restore original values)
        DB::table('question_options')
            ->whereExists(function ($query) {
                $query->select(DB::raw(1))
                      ->from('questions')
                      ->whereColumn('questions.id', 'question_options.question_id')
                      ->whereExists(function ($subQuery) {
                          $subQuery->select(DB::raw(1))
                                   ->from('exams')
                                   ->whereColumn('exams.id', 'questions.exam_id')
                                   ->where('exams.is_real_exam', true);
                      });
            })
            ->orderBy('id')
            ->chunk(500, function ($options) {
                // Check if already encrypted
                if (!str_starts_with($options->option_text, 'eyJ')) {
                    try {
                        DB::table('question_options')->where('id', $options->id)->update([
                            'option_text' => Crypt::decryptString($options->option_text),
                        ]);
                    } catch (DecryptException $e) {
                        // If decryption fails, keep encrypted and log error
                        \Log::error('Failed to decrypt option during rollback', [
                            'option_id' => $options->id,
                            'error' => $e->getMessage()
                        ]);
                    }
                }
            });
    }
};
