<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('crawler_logs', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('crawler_source_id')->constrained('crawler_sources')->onDelete('cascade');
            $table->integer('records_found')->default(0);
            $table->integer('changes_detected')->default(0);
            $table->enum('status', ['SUCCESS', 'FAILED'])->default('SUCCESS');
            $table->text('error_message')->nullable();
            $table->timestamp('started_at');
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('crawler_logs');
    }
};
