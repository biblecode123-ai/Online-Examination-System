<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * This table tracks deleted records for delta synchronization.
     * It allows mobile clients to know which records have been deleted
     * since their last sync without needing soft deletes on every table.
     */
    public function up(): void
    {
        Schema::create('delta_sync_tracking', function (Blueprint $table) {
            $table->id();
            $table->string('model_type', 100); // Full class name of the model
            $table->unsignedBigInteger('model_id'); // ID of the deleted record
            $table->timestamp('deleted_at'); // When the record was deleted
            $table->timestamp('created_at')->useCurrent();

            // Indexes for efficient queries
            $table->index(['model_type', 'deleted_at']);
            $table->index('deleted_at');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('delta_sync_tracking');
    }
};
