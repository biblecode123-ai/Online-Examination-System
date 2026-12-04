<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sub_topics', function (Blueprint $table) {
            if (Schema::hasColumn('sub_topics', 'name')) {
                $table->string('name')->nullable()->change();
            }
        });
    }

    public function down(): void
    {
        Schema::table('sub_topics', function (Blueprint $table) {
            $table->string('name')->nullable(false)->change();
        });
    }
};
