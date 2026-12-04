<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('document_chunks', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('document_id');
            $table->unsignedSmallInteger('chunk_number');
            $table->unsignedSmallInteger('start_page')->nullable();
            $table->unsignedSmallInteger('end_page')->nullable();
            $table->longText('text');
            $table->enum('status', ['pending', 'processing', 'completed', 'failed', 'retrying'])->default('pending');
            $table->unsignedInteger('questions_generated')->default(0);
            $table->float('processing_time')->nullable()->comment('seconds');
            $table->json('ai_response')->nullable();
            $table->text('error')->nullable();
            $table->unsignedSmallInteger('retry_count')->default(0);
            $table->timestamps();

            $table->foreign('document_id')->references('id')->on('source_documents')->onDelete('cascade');
            $table->index(['document_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('document_chunks');
    }
};
