<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Question Import Items — one row per extracted question.
 *
 * This is the review-lifecycle record between "PDF text extracted" and
 * "question seeded into the production question bank". Questions only
 * reach the bank after an admin approves them here.
 *
 * Reuses the existing AI Import pipeline (source_documents + document_chunks).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('question_import_items', function (Blueprint $table) {
            $table->id();

            // Job + provenance
            $table->foreignId('document_id')->constrained('source_documents')->cascadeOnDelete();
            $table->foreignId('chunk_id')->nullable()->constrained('document_chunks')->nullOnDelete();
            $table->unsignedInteger('source_page')->nullable();       // page in the source PDF
            $table->unsignedInteger('source_question_number')->nullable(); // number printed in the PDF

            // Raw + parsed content (kept separately so re-parsing never loses the original)
            $table->longText('raw_text')->nullable();
            $table->text('question_text')->nullable();
            $table->json('options')->nullable();                       // [{text, is_correct}]
            $table->string('answer_source')->nullable();               // extracted | manual | ai_generated
            $table->text('explanation')->nullable();
            $table->string('explanation_source')->nullable();          // extracted | manual | ai_generated | null

            // Deterministic classification
            $table->string('question_type')->default('multiple_choice'); // existing bank values only
            $table->string('difficulty')->nullable();
            $table->string('bloom_level')->nullable();

            // Blueprint mapping — IDs reference EXISTING entities only (never created by the importer)
            $table->unsignedBigInteger('course_id')->nullable();
            $table->unsignedBigInteger('chapter_id')->nullable();
            $table->unsignedBigInteger('topic_id')->nullable();
            $table->unsignedBigInteger('sub_topic_id')->nullable();
            $table->string('mapping_status')->default('needs_review');  // complete | partial | needs_review

            // Lifecycle: validation → duplicate → review → import
            $table->string('validation_status')->default('pending');    // valid | needs_review | invalid
            $table->text('validation_errors')->nullable();              // JSON array of human-readable errors
            $table->string('duplicate_status')->default('unknown');     // none | duplicate | unique
            $table->unsignedBigInteger('duplicate_of_question_id')->nullable();
            $table->string('review_status')->default('pending');        // pending | approved | rejected
            $table->string('import_status')->default('pending');        // pending | imported | skipped | failed
            $table->unsignedBigInteger('imported_question_id')->nullable();
            $table->text('error_message')->nullable();

            $table->timestamps();

            $table->index(['document_id', 'validation_status']);
            $table->index(['document_id', 'review_status']);
            $table->index(['document_id', 'source_page']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('question_import_items');
    }
};
