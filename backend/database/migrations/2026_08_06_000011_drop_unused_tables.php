<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Drop unused tables (safe — no code reads/writes these)
        Schema::dropIfExists('crawler_logs');
        Schema::dropIfExists('discovered_entities');
        Schema::dropIfExists('content_topics');
        Schema::dropIfExists('feature_settings');
        Schema::dropIfExists('ai_import_settings');
    }

    public function down(): void
    {
        // These tables are being dropped as dead code.
        // Not worth restoring in a rollback.
    }
};
