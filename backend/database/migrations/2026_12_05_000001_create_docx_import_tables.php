<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Reviewable Word (.docx) question imports for teacher real exams.
 *
 * docx_imports        one uploaded document
 * docx_import_questions  the extracted drafts, each reviewable/editable and
 *                         linked to the real question once imported.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('docx_imports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('exam_id')->constrained('exams')->cascadeOnDelete();
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('original_filename');
            $table->unsignedBigInteger('size')->default(0);
            $table->string('storage_path')->nullable();
            $table->string('status')->default('uploaded'); // uploaded|extracted|importing|imported|partial|failed
            $table->json('stats')->nullable();
            $table->json('warnings')->nullable();
            $table->json('settings')->nullable();
            $table->text('error')->nullable();
            $table->timestamp('extracted_at')->nullable();
            $table->timestamp('imported_at')->nullable();
            $table->timestamps();

            $table->index(['exam_id', 'created_at']);
        });

        Schema::create('docx_import_questions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('docx_import_id')->constrained('docx_imports')->cascadeOnDelete();
            $table->unsignedInteger('position')->default(0);
            $table->string('question_type')->default('multiple_choice');
            $table->string('status')->default('draft'); // draft|skipped|imported|failed
            $table->foreignId('question_id')->nullable()->constrained('questions')->nullOnDelete();
            $table->json('problems')->nullable();
            $table->json('payload')->nullable();
            $table->text('error')->nullable();
            $table->timestamp('imported_at')->nullable();
            $table->timestamps();

            $table->unique(['docx_import_id', 'position']);
            $table->index(['docx_import_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('docx_import_questions');
        Schema::dropIfExists('docx_imports');
    }
};
