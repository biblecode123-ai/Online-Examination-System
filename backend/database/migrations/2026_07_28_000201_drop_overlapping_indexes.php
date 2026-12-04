<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Drop overlapping single-column indexes that are covered by composite indexes.
     * These single-column indexes are redundant because queries can use the composite index.
     *
     * @return void
     */
    public function up(): void
    {
        try {
            Schema::table('exam_attempts', function (Blueprint $table) {
                // exam_id single index covered by exam_attempts_exam_status_index (exam_id, status)
                $table->dropIndex('exam_attempts_exam_id_index');
            });
        } catch (\Exception $e) {
            // Index may not exist, continue
        }

        try {
            Schema::table('exam_attempts', function (Blueprint $table) {
                // status single index covered by idx_dashboard_status_created (status, created_at)
                $table->dropIndex('idx_attempts_status');
            });
        } catch (\Exception $e) {
            // Index may not exist, continue
        }

        try {
            Schema::table('exam_shuffle_settings', function (Blueprint $table) {
                // exam_id single index covered by exam_shuffle_settings_exam_id_enabled_index (exam_id, enabled)
                $table->dropIndex('exam_shuffle_settings_exam_id_index');
            });
        } catch (\Exception $e) {
            // Index may not exist, continue
        }

        try {
            Schema::table('leaderboard_snapshots', function (Blueprint $table) {
                // period single index covered by leaderboard_snapshots_period_user_id_period_start_unique (period, user_id, period_start)
                $table->dropIndex('leaderboard_snapshots_period_index');
            });
        } catch (\Exception $e) {
            // Index may not exist, continue
        }

        try {
            Schema::table('leaderboards', function (Blueprint $table) {
                // student_id single index covered by idx_leaderboard_student_exam (student_id, exam_id)
                // Note: IDX_27CC41EA76ED395 was already dropped in duplicate indexes migration
                // $table->dropIndex('IDX_27CC41EA76ED395');
            });
        } catch (\Exception $e) {
            // Index may not exist, continue
        }

        try {
            Schema::table('leaderboards', function (Blueprint $table) {
                // leaderboard_type single index covered by idx_leaderboards_type_score (leaderboard_type, score)
                $table->dropIndex('leaderboards_type_index');
            });
        } catch (\Exception $e) {
            // Index may not exist, continue
        }

        try {
            Schema::table('leaderboards', function (Blueprint $table) {
                // category_id single index covered by leaderboards_category_type_index (category_id, leaderboard_type)
                $table->dropIndex('leaderboards_category_id_index');
            });
        } catch (\Exception $e) {
            // Index may not exist, continue
        }

        try {
            Schema::table('points_ledgers', function (Blueprint $table) {
                // user_id single index covered by points_ledger_user_id_source_type_index (user_id, source_type)
                $table->dropIndex('points_ledger_user_id_index');
            });
        } catch (\Exception $e) {
            // Index may not exist, continue
        }

        try {
            Schema::table('question_stats', function (Blueprint $table) {
                // exam_id single index covered by question_statistics_exam_id_question_id_unique (exam_id, question_id)
                $table->dropIndex('question_stats_exam_id_index');
            });
        } catch (\Exception $e) {
            // Index may not exist, continue
        }

        try {
            Schema::table('questions', function (Blueprint $table) {
                // topic_id single index covered by questions_topic_approved_index (topic_id, approved)
                $table->dropIndex('questions_topic_id_index');
            });
        } catch (\Exception $e) {
            // Index may not exist, continue
        }

        try {
            Schema::table('questions', function (Blueprint $table) {
                // created_by single index covered by questions_creator_date_index (created_by, created_at)
                $table->dropIndex('questions_created_by_index');
            });
        } catch (\Exception $e) {
            // Index may not exist, continue
        }

        try {
            Schema::table('questions', function (Blueprint $table) {
                // approved single index covered by idx_questions_approved_type (approved, question_type)
                $table->dropIndex('questions_approved_index');
            });
        } catch (\Exception $e) {
            // Index may not exist, continue
        }

        try {
            Schema::table('student_answers', function (Blueprint $table) {
                // attempt_id single index covered by student_answers_attempt_question_index (attempt_id, question_id)
                $table->dropIndex('student_answers_attempt_id_index');
            });
        } catch (\Exception $e) {
            // Index may not exist, continue
        }

        try {
            Schema::table('student_testimonials', function (Blueprint $table) {
                // is_approved single index covered by student_testimonials_is_approved_is_featured_index (is_approved, is_featured)
                $table->dropIndex('student_testimonials_is_featured_index');
            });
        } catch (\Exception $e) {
            // Index may not exist, continue
        }

        try {
            Schema::table('student_weakness_snapshots', function (Blueprint $table) {
                // (user_id, analyzed_type) covered by idx_weakness_user_type_class (user_id, analyzed_type, classification)
                $table->dropIndex('student_weakness_snapshots_user_id_analyzed_type_index');
            });
        } catch (\Exception $e) {
            // Index may not exist, continue
        }

        try {
            Schema::table('study_sessions', function (Blueprint $table) {
                // study_plan_task_id single index covered by task_session_type_idx (study_plan_task_id, session_type)
                $table->dropIndex('idx_study_sessions_task_id');
            });
        } catch (\Exception $e) {
            // Index may not exist, continue
        }

        try {
            Schema::table('subscription_payments', function (Blueprint $table) {
                // status single index covered by idx_payments_status_date (status, created_at)
                $table->dropIndex('idx_payments_status');
            });
        } catch (\Exception $e) {
            // Index may not exist, continue
        }

        try {
            Schema::table('subscriptions', function (Blueprint $table) {
                // status single index covered by idx_subscriptions_status_start (status, start_date)
                $table->dropIndex('idx_subscriptions_status');
            });
        } catch (\Exception $e) {
            // Index may not exist, continue
        }

        try {
            Schema::table('user_activity_logs', function (Blueprint $table) {
                // user_id single index covered by idx_user_activity_logs_user_date (user_id, created_at)
                $table->dropIndex('idx_user_activity_logs_user_id');
            });
        } catch (\Exception $e) {
            // Index may not exist, continue
        }

        try {
            Schema::table('user_activity_sessions', function (Blueprint $table) {
                // user_id single index covered by user_activity_sessions_user_id_start_time_index (user_id, start_time)
                $table->dropIndex('user_activity_sessions_user_id_index');
            });
        } catch (\Exception $e) {
            // Index may not exist, continue
        }

        try {
            Schema::table('user_rewards', function (Blueprint $table) {
                // user_id single index covered by user_rewards_user_status_end_idx (user_id, status, end_date)
                $table->dropIndex('user_rewards_user_id_index');
            });
        } catch (\Exception $e) {
            // Index may not exist, continue
        }

        try {
            Schema::table('user_rewards', function (Blueprint $table) {
                // status single index covered by user_rewards_status_reward_end_idx (status, reward_type, end_date)
                $table->dropIndex('user_rewards_status_index');
            });
        } catch (\Exception $e) {
            // Index may not exist, continue
        }
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down(): void
    {
        Schema::table('exam_attempts', function (Blueprint $table) {
            $table->index('exam_id', 'exam_attempts_exam_id_index');
        });

        Schema::table('exam_attempts', function (Blueprint $table) {
            $table->index('status', 'idx_attempts_status');
        });

        Schema::table('exam_shuffle_settings', function (Blueprint $table) {
            $table->index('exam_id', 'exam_shuffle_settings_exam_id_index');
        });

        Schema::table('leaderboard_snapshots', function (Blueprint $table) {
            $table->index('period', 'leaderboard_snapshots_period_index');
        });

        Schema::table('leaderboards', function (Blueprint $table) {
            // student_id single index covered by idx_leaderboard_student_exam (student_id, exam_id)
            // Note: IDX_27CC41EA76ED395 was already dropped in duplicate indexes migration
            // $table->index('student_id', 'IDX_27CC41EA76ED395');
        });

        Schema::table('leaderboards', function (Blueprint $table) {
            $table->index('leaderboard_type', 'leaderboards_type_index');
        });

        Schema::table('leaderboards', function (Blueprint $table) {
            $table->index('category_id', 'leaderboards_category_id_index');
        });

        Schema::table('points_ledgers', function (Blueprint $table) {
            $table->index('user_id', 'points_ledger_user_id_index');
        });

        Schema::table('question_stats', function (Blueprint $table) {
            $table->index('exam_id', 'question_stats_exam_id_index');
        });

        Schema::table('questions', function (Blueprint $table) {
            $table->index('topic_id', 'questions_topic_id_index');
        });

        Schema::table('questions', function (Blueprint $table) {
            $table->index('created_by', 'questions_created_by_index');
        });

        Schema::table('questions', function (Blueprint $table) {
            $table->index('approved', 'questions_approved_index');
        });

        Schema::table('student_answers', function (Blueprint $table) {
            $table->index('attempt_id', 'student_answers_attempt_id_index');
        });

        Schema::table('student_testimonials', function (Blueprint $table) {
            $table->index('is_approved', 'student_testimonials_is_featured_index');
        });

        Schema::table('student_weakness_snapshots', function (Blueprint $table) {
            $table->index(['user_id', 'analyzed_type'], 'student_weakness_snapshots_user_id_analyzed_type_index');
        });

        Schema::table('study_sessions', function (Blueprint $table) {
            $table->index('study_plan_task_id', 'idx_study_sessions_task_id');
        });

        Schema::table('subscription_payments', function (Blueprint $table) {
            $table->index('status', 'idx_payments_status');
        });

        Schema::table('subscriptions', function (Blueprint $table) {
            $table->index('status', 'idx_subscriptions_status');
        });

        Schema::table('user_activity_logs', function (Blueprint $table) {
            $table->index('user_id', 'idx_user_activity_logs_user_id');
        });

        Schema::table('user_activity_sessions', function (Blueprint $table) {
            $table->index('user_id', 'user_activity_sessions_user_id_index');
        });

        Schema::table('user_rewards', function (Blueprint $table) {
            $table->index('user_id', 'user_rewards_user_id_index');
        });

        Schema::table('user_rewards', function (Blueprint $table) {
            $table->index('status', 'user_rewards_status_index');
        });
    }
};
