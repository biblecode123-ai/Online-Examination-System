<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('crawl_results', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('source_id')->constrained('crawler_sources')->onDelete('cascade');
            $table->json('data');
            $table->string('status');
            $table->timestamps();
            $table->softDeletes();
            
            $table->index('source_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('crawl_results');
    }
};
