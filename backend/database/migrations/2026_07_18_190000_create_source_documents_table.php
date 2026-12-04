<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('source_documents', function (Blueprint $table) {
            $table->id();
            $table->string('filename');
            $table->string('original_name');
            $table->string('mime_type');
            $table->unsignedBigInteger('size');
            $table->string('storage_path');
            $table->unsignedBigInteger('uploaded_by');
            $table->enum('status', ['uploaded', 'extracting', 'extracted', 'processing', 'processed', 'importing', 'imported', 'failed'])->default('uploaded');
            $table->timestamp('processing_started_at')->nullable();
            $table->timestamp('processing_finished_at')->nullable();
            $table->float('processing_time')->nullable()->comment('seconds');
            $table->unsignedSmallInteger('total_pages')->default(0);
            $table->unsignedSmallInteger('total_chunks')->default(0);
            $table->unsignedInteger('questions_found')->default(0);
            $table->unsignedInteger('questions_imported')->default(0);
            $table->unsignedInteger('questions_skipped')->default(0);
            $table->unsignedInteger('duplicates_found')->default(0);
            $table->unsignedInteger('errors_count')->default(0);
            $table->text('errors')->nullable();
            $table->string('ai_provider')->nullable();
            $table->string('ai_model')->nullable();
            $table->string('import_mode')->default('extraction')->comment('extraction or generation');
            $table->string('language')->default('en');
            $table->json('settings')->nullable()->comment('override settings for this import');
            $table->timestamps();
            $table->foreign('uploaded_by')->references('id')->on('users')->onDelete('cascade');
            $table->index('status');
            $table->index('uploaded_by');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('source_documents');
    }
};
