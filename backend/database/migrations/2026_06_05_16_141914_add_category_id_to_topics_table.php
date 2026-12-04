<?php

use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up(): void
    {
        // This migration was originally meant to add category_id but
        // direct relationship between topics and exam_categories was removed.
        // Keeping the file for migration history purposes only.
    }

    public function down(): void
    {
        // No changes needed
    }
};
