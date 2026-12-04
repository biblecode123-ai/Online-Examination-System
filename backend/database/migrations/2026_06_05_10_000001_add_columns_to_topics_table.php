<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up()
    {
        Schema::table('topics', function (Blueprint $table) {
            if (!Schema::hasColumn('topics', 'is_active')) {
                $table->boolean('is_active')->default(true);
            }
            if (!Schema::hasColumn('topics', 'difficulty')) {
                $table->string('difficulty')->nullable();
            }
            if (!Schema::hasColumn('topics', 'name')) {
                $table->string('name')->nullable();
            }
        });
    }

    public function down()
    {
        Schema::table('topics', function (Blueprint $table) {
            $table->dropColumn(['is_active', 'difficulty', 'name']);
        });
    }
};