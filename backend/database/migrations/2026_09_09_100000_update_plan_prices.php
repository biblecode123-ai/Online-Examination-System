<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        DB::table('plans')->where('id', 2)->update(['price' => '500.00']);
        DB::table('plans')->where('id', 3)->update(['price' => '1000.00']);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        DB::table('plans')->where('id', 2)->update(['price' => '200.00']);
        DB::table('plans')->where('id', 3)->update(['price' => '400.00']);
    }
};
