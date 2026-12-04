<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('internal_metrics', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('name');
            $table->decimal('value', 15, 2);
            $table->timestamp('recorded_at');
            $table->timestamps();
            $table->softDeletes();
            
            $table->index('name');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('internal_metrics');
    }
};
