<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private function indexExists(string $table, string $indexName): bool
    {
        try {
            $driver = DB::getDriverName();
            if ($driver === 'sqlite') {
                $indexes = DB::select("PRAGMA index_list({$table})");
                foreach ($indexes as $index) {
                    $info = DB::select("PRAGMA index_info(" . $index->name . ")");
                    if (!empty($info)) return true;
                }
                return false;
            }
            return DB::select("SHOW INDEX FROM {$table} WHERE Key_name = ?", [$indexName]) !== [];
        } catch (\Exception $e) {
            return false;
        }
    }

    private function tableExists(string $table): bool
    {
        try {
            return Schema::hasTable($table);
        } catch (\Exception $e) {
            return false;
        }
    }
    /**
     * Run the migrations.
     *
     * This migration adds comprehensive indexes to optimize database queries.
     *
     * INDEX TYPES EXPLAINED:
     * ----------------------
     * 1. REGULAR INDEXES (->index())
     *    - Speeds up WHERE clause lookups
     *    - Used for filtering and sorting
     *
     * 2. UNIQUE INDEXES (->unique())
     *    - Ensures data uniqueness
     *    - Also acts as an index for faster lookups
     *
     * 3. COMPOSITE INDEXES (->index(['col1', 'col2']))
     *    - Optimizes queries using multiple columns together
     *    - Column order matters - put most selective first
     *
     * WHY EACH INDEX IMPROVES PERFORMANCE:
     * --------------------------------------
     * - Without indexes: Full table scan (O(n) - checks every row)
     * - With indexes: Index seek (O(log n) - jumps directly to matching rows)
     * - For 10,000 rows: ~10,000 comparisons vs ~14 comparisons
     */
    public function up(): void
    {
        // ============================================
        // USERS TABLE INDEXES
        // ============================================

        // Index on role for filtering users by role (admin, encoder, student)
        // WHY: Frequently used in role-based queries and middleware checks
        Schema::table('users', function (Blueprint $table) {
            if (!$this->indexExists('users', 'users_role_index')) {
                $table->index('role', 'users_role_index');
            }
        });

        // Composite index on (role, created_at) for admin dashboards
        // WHY: Optimizes queries filtering by role AND sorting by creation date
        Schema::table('users', function (Blueprint $table) {
            if (!$this->indexExists('users', 'users_role_created_index')) {
                $table->index(['role', 'created_at'], 'users_role_created_index');
            }
        });

        // Index on telegram_username for Telegram integration lookups
        // WHY: Speeds up queries finding users by Telegram username
        Schema::table('users', function (Blueprint $table) {
            if (!$this->indexExists('users', 'users_telegram_username_index')) {
                $table->index('telegram_username', 'users_telegram_username_index');
            }
        });

        // ============================================
        // QUESTIONS TABLE INDEXES
        // ============================================

        // Index on topic_id for fetching questions by topic
        // WHY: Foreign key frequently used in joins and WHERE clauses
        Schema::table('questions', function (Blueprint $table) {
            if (!$this->indexExists('questions', 'questions_topic_id_index')) {
                $table->index('topic_id', 'questions_topic_id_index');
            }
        });

        // Index on created_by for fetching questions by creator
        // WHY: Used in encoder dashboards and question management
        Schema::table('questions', function (Blueprint $table) {
            if (!$this->indexExists('questions', 'questions_created_by_index')) {
                $table->index('created_by', 'questions_created_by_index');
            }
        });

        // Index on approved for filtering pending/approved questions
        // WHY: Frequently used in moderation queues and approval workflows
        Schema::table('questions', function (Blueprint $table) {
            if (!$this->indexExists('questions', 'questions_approved_index')) {
                $table->index('approved', 'questions_approved_index');
            }
        });

        // Composite index on (topic_id, approved) for fetching active questions by topic
        // WHY: Optimizes the most common query pattern - active questions in a topic
        Schema::table('questions', function (Blueprint $table) {
            if (!$this->indexExists('questions', 'questions_topic_approved_index')) {
                $table->index(['topic_id', 'approved'], 'questions_topic_approved_index');
            }
        });

        // Composite index on (created_by, created_at) for user's question history
        // WHY: Optimizes encoder performance dashboards
        Schema::table('questions', function (Blueprint $table) {
            if (!$this->indexExists('questions', 'questions_creator_date_index')) {
                $table->index(['created_by', 'created_at'], 'questions_creator_date_index');
            }
        });

        // Index on question_type for filtering by question type
        // WHY: Used in exam preparation and question banking
        Schema::table('questions', function (Blueprint $table) {
            if (!$this->indexExists('questions', 'questions_type_index')) {
                $table->index('question_type', 'questions_type_index');
            }
        });

        // ============================================
        // EXAMS TABLE INDEXES
        // ============================================

        // Index on category_id for fetching exams by category
        // WHY: Foreign key used in category-based exam listings
        Schema::table('exams', function (Blueprint $table) {
            if (!$this->indexExists('exams', 'exams_category_id_index')) {
                $table->index('category_id', 'exams_category_id_index');
            }
        });

        // Index on created_by for fetching exams by creator
        // WHY: Used in encoder/teacher dashboards
        Schema::table('exams', function (Blueprint $table) {
            if (!$this->indexExists('exams', 'exams_created_by_index')) {
                $table->index('created_by', 'exams_created_by_index');
            }
        });

        // Index on exam_type for filtering exam types
        // WHY: Separates normal vs gaming mode exams
        Schema::table('exams', function (Blueprint $table) {
            if (!$this->indexExists('exams', 'exams_type_index')) {
                $table->index('exam_type', 'exams_type_index');
            }
        });

        // Composite index on (category_id, created_at) for recent exams in category
        // WHY: Optimizes category-based exam listings with date sorting
        Schema::table('exams', function (Blueprint $table) {
            if (!$this->indexExists('exams', 'exams_category_date_index')) {
                $table->index(['category_id', 'created_at'], 'exams_category_date_index');
            }
        });

        // Composite index on (exam_type, created_at) for recent exams by type
        Schema::table('exams', function (Blueprint $table) {
            if (!$this->indexExists('exams', 'exams_type_date_index')) {
                $table->index(['exam_type', 'created_at'], 'exams_type_date_index');
            }
        });

        // ============================================
        // EXAM_ATTEMPTS TABLE INDEXES
        // NOTE: The exam_attempts table does not have a 'status' column
        // Only adding indexes for columns that actually exist
        // ============================================

        // Index on student_id for fetching student's exam history
        // WHY: Critical for student progress tracking and performance analytics
        Schema::table('exam_attempts', function (Blueprint $table) {
            if (!$this->indexExists('exam_attempts', 'exam_attempts_student_id_index')) {
                $table->index('student_id', 'exam_attempts_student_id_index');
            }
        });

        // Index on exam_id for fetching attempts on specific exam
        // WHY: Used in exam analytics and leaderboard generation
        Schema::table('exam_attempts', function (Blueprint $table) {
            if (!$this->indexExists('exam_attempts', 'exam_attempts_exam_id_index')) {
                $table->index('exam_id', 'exam_attempts_exam_id_index');
            }
        });

        // Composite index on (student_id, exam_id) for student exam progress
        // WHY: Optimizes "has student completed this exam?" queries
        Schema::table('exam_attempts', function (Blueprint $table) {
            if (!$this->indexExists('exam_attempts', 'exam_attempts_student_exam_index')) {
                $table->index(['student_id', 'exam_id'], 'exam_attempts_student_exam_index');
            }
        });

        // Composite index on (student_id, created_at) for recent student activity
        Schema::table('exam_attempts', function (Blueprint $table) {
            if (Schema::hasColumn('exam_attempts', 'created_at') && !$this->indexExists('exam_attempts', 'exam_attempts_student_date_index')) {
                $table->index(['student_id', 'created_at'], 'exam_attempts_student_date_index');
            }
        });

        // Index on score for sorting by score (leaderboards)
        // WHY: Essential for ranking and leaderboard queries
        Schema::table('exam_attempts', function (Blueprint $table) {
            if (!$this->indexExists('exam_attempts', 'exam_attempts_score_index')) {
                $table->index('score', 'exam_attempts_score_index');
            }
        });

        // ============================================
        // EXAM_QUESTIONS TABLE INDEXES
        // ============================================

        // Index on exam_id for fetching questions in an exam
        // WHY: Used when loading exam content
        if ($this->tableExists('exam_questions')) {
            Schema::table('exam_questions', function (Blueprint $table) {
                if (!$this->indexExists('exam_questions', 'exam_questions_exam_id_index')) {
                    $table->index('exam_id', 'exam_questions_exam_id_index');
                }
            });
        }

        // Index on question_id for finding which exams contain a question
        // WHY: Used in question reuse analysis
        if ($this->tableExists('exam_questions')) {
            Schema::table('exam_questions', function (Blueprint $table) {
                if (!$this->indexExists('exam_questions', 'exam_questions_question_id_index')) {
                    $table->index('question_id', 'exam_questions_question_id_index');
                }
            });
        }

        // Composite index for exam question ordering
        if ($this->tableExists('exam_questions')) {
            Schema::table('exam_questions', function (Blueprint $table) {
                if (!$this->indexExists('exam_questions', 'exam_questions_exam_order_index')) {
                    $table->index(['exam_id', 'order_number'], 'exam_questions_exam_order_index');
                }
            });
        }

        // ============================================
        // LEADERBOARD TABLE INDEXES
        // ============================================

        if ($this->tableExists('leaderboards')) {
            // Index on student_id for user's ranking positions
            // WHY: Critical for "what's my rank?" queries
            Schema::table('leaderboards', function (Blueprint $table) {
                if (!$this->indexExists('leaderboards', 'leaderboards_student_id_index')) {
                    $table->index('student_id', 'leaderboards_student_id_index');
                }
            });

            // Index on exam_id for exam-specific leaderboards
            // WHY: Used when viewing leaderboard for specific exam
            Schema::table('leaderboards', function (Blueprint $table) {
                if (!$this->indexExists('leaderboards', 'leaderboards_exam_id_index')) {
                    $table->index('exam_id', 'leaderboards_exam_id_index');
                }
            });

            // Index on rank for ordered leaderboard retrieval
            // WHY: Speeds up rank-based sorting
            Schema::table('leaderboards', function (Blueprint $table) {
                if (!$this->indexExists('leaderboards', 'leaderboards_rank_index')) {
                    $table->index('rank', 'leaderboards_rank_index');
                }
            });
        }

        // ============================================
        // QUESTION_OPTIONS TABLE INDEXES
        // ============================================

        // Index on question_id for fetching options for a question
        // WHY: Required when displaying question with options
        Schema::table('question_options', function (Blueprint $table) {
            if (!$this->indexExists('question_options', 'question_options_question_id_index')) {
                $table->index('question_id', 'question_options_question_id_index');
            }
        });

        // Index on is_correct for finding correct answers
        // WHY: Used in answer validation and analytics
        Schema::table('question_options', function (Blueprint $table) {
            if (!$this->indexExists('question_options', 'question_options_is_correct_index')) {
                $table->index('is_correct', 'question_options_is_correct_index');
            }
        });

        // ============================================
        // STUDENT_ANSWERS TABLE INDEXES
        // ============================================

        // Index on attempt_id for fetching answers in an attempt
        // WHY: Required when reviewing exam submissions
        Schema::table('student_answers', function (Blueprint $table) {
            if (!$this->indexExists('student_answers', 'student_answers_attempt_id_index')) {
                $table->index('attempt_id', 'student_answers_attempt_id_index');
            }
        });

        // Index on question_id for answer analytics
        // WHY: Used in question difficulty analysis
        Schema::table('student_answers', function (Blueprint $table) {
            if (!$this->indexExists('student_answers', 'student_answers_question_id_index')) {
                $table->index('question_id', 'student_answers_question_id_index');
            }
        });

        // Composite index for answer lookup
        Schema::table('student_answers', function (Blueprint $table) {
            if (!$this->indexExists('student_answers', 'student_answers_attempt_question_index')) {
                $table->index(['attempt_id', 'question_id'], 'student_answers_attempt_question_index');
            }
        });

        // ============================================
        // STUDENT_ACTIVITY_LOGS TABLE INDEXES
        // ============================================

        if ($this->tableExists('student_activity_logs')) {
            // Index on student_id for user activity history
            // WHY: Used in student progress tracking
            Schema::table('student_activity_logs', function (Blueprint $table) {
                if (!$this->indexExists('student_activity_logs', 'student_activity_logs_student_id_index')) {
                    $table->index('student_id', 'student_activity_logs_student_id_index');
                }
            });

            // Index on activity_type for filtering by activity type
            // WHY: Used in activity-based filtering
            Schema::table('student_activity_logs', function (Blueprint $table) {
                if (!$this->indexExists('student_activity_logs', 'student_activity_logs_type_index')) {
                    $table->index('activity_type', 'student_activity_logs_type_index');
                }
            });

            // Composite index on (student_id, created_at) for recent activity
            // WHY: Optimizes "what did student do recently?" queries
            Schema::table('student_activity_logs', function (Blueprint $table) {
                if (!$this->indexExists('student_activity_logs', 'student_activity_logs_student_date_index')) {
                    $table->index(['student_id', 'created_at'], 'student_activity_logs_student_date_index');
                }
            });

            // Composite index on (activity_type, created_at) for activity trends
            Schema::table('student_activity_logs', function (Blueprint $table) {
                if (!$this->indexExists('student_activity_logs', 'student_activity_logs_type_date_index')) {
                    $table->index(['activity_type', 'created_at'], 'student_activity_logs_type_date_index');
                }
            });
        }

        // ============================================
        // POSTS TABLE INDEXES (Blog)
        // NOTE: status, slug, and published_at indexes already exist from table creation
        // Only adding composite index for (status, published_at) for published posts sorted by date
        // ============================================

        // Composite index for published posts sorted by date
        if ($this->tableExists('posts')) {
            Schema::table('posts', function (Blueprint $table) {
                if (!$this->indexExists('posts', 'posts_status_published_index')) {
                    $table->index(['status', 'published_at'], 'posts_status_published_index');
                }
            });
        }

        // ============================================
        // PAYMENTS TABLE INDEXES
        // NOTE: user_id and payment_status indexes already exist from table creation
        // Only adding composite index for user payment history by date
        // ============================================

        if ($this->tableExists('payments')) {
            // Composite index for user payment history by date
            Schema::table('payments', function (Blueprint $table) {
                if (!$this->indexExists('payments', 'payments_user_date_index')) {
                    $table->index(['user_id', 'created_at'], 'payments_user_date_index');
                }
            });
        }

        // ============================================
        // TELEGRAM_CAMPAIGNS TABLE INDEXES
        // NOTE: The telegram_campaigns table does not have status, campaign_type, or scheduled_at columns
        // Only foreign key indexes exist from table creation
        // ============================================
        // No additional indexes can be added - columns do not exist in the table
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // Users table
        Schema::table('users', function (Blueprint $table) {
            $table->dropIndex('users_role_index');
            $table->dropIndex('users_role_created_index');
            $table->dropIndex('users_telegram_username_index');
        });

        // Questions table
        Schema::table('questions', function (Blueprint $table) {
            $table->dropIndex('questions_topic_id_index');
            $table->dropIndex('questions_created_by_index');
            $table->dropIndex('questions_approved_index');
            $table->dropIndex('questions_topic_approved_index');
            $table->dropIndex('questions_creator_date_index');
            $table->dropIndex('questions_type_index');
        });

        // Exams table
        Schema::table('exams', function (Blueprint $table) {
            $table->dropIndex('exams_category_id_index');
            $table->dropIndex('exams_created_by_index');
            $table->dropIndex('exams_type_index');
            $table->dropIndex('exams_category_date_index');
            $table->dropIndex('exams_type_date_index');
        });

        // Exam attempts table - only drop indexes for columns that exist
        Schema::table('exam_attempts', function (Blueprint $table) {
            $table->dropIndex('exam_attempts_student_id_index');
            $table->dropIndex('exam_attempts_exam_id_index');
            $table->dropIndex('exam_attempts_student_exam_index');
            $table->dropIndex('exam_attempts_student_date_index');
            $table->dropIndex('exam_attempts_score_index');
        });

        // Exam questions table
        Schema::table('exam_questions', function (Blueprint $table) {
            $table->dropIndex('exam_questions_exam_id_index');
            $table->dropIndex('exam_questions_question_id_index');
            $table->dropIndex('exam_questions_exam_order_index');
        });

        // Leaderboard table
        Schema::table('leaderboards', function (Blueprint $table) {
            $table->dropIndex('leaderboards_student_id_index');
            $table->dropIndex('leaderboards_exam_id_index');
            $table->dropIndex('leaderboards_rank_index');
        });

        // Question options table
        Schema::table('question_options', function (Blueprint $table) {
            $table->dropIndex('question_options_question_id_index');
            $table->dropIndex('question_options_is_correct_index');
        });

        // Student answers table
        Schema::table('student_answers', function (Blueprint $table) {
            $table->dropIndex('student_answers_attempt_id_index');
            $table->dropIndex('student_answers_question_id_index');
            $table->dropIndex('student_answers_attempt_question_index');
        });

        // Student activity logs table
        Schema::table('student_activity_logs', function (Blueprint $table) {
            $table->dropIndex('student_activity_logs_student_id_index');
            $table->dropIndex('student_activity_logs_type_index');
            $table->dropIndex('student_activity_logs_student_date_index');
            $table->dropIndex('student_activity_logs_type_date_index');
        });

        // Posts table - only drop composite index (single-column indexes already exist from table creation)
        if ($this->tableExists('posts')) {
            Schema::table('posts', function (Blueprint $table) {
                $table->dropIndex('posts_status_published_index');
            });
        }

        // Payments table - only drop composite index (single-column indexes already exist from table creation)
        Schema::table('payments', function (Blueprint $table) {
            $table->dropIndex('payments_user_date_index');
        });

        // Telegram campaigns table - no indexes to drop (none were added as columns don't exist)
        // Original table has only foreign key indexes from creation
    }
};
