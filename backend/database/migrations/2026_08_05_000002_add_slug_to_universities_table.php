<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('universities', function (Blueprint $table) {
            $table->string('slug')->nullable()->after('name_en');
        });

        // Generate slugs for existing universities
        $universities = DB::table('universities')->select('id', 'name_en')->get();
        foreach ($universities as $uni) {
            $slug = Str::slug($uni->name_en);
            // Ensure uniqueness
            $originalSlug = $slug;
            $counter = 1;
            while (DB::table('universities')->where('slug', $slug)->where('id', '!=', $uni->id)->exists()) {
                $slug = $originalSlug . '-' . $counter;
                $counter++;
            }
            DB::table('universities')->where('id', $uni->id)->update(['slug' => $slug]);
        }

        Schema::table('universities', function (Blueprint $table) {
            $table->unique('slug');
            $table->index('slug', 'idx_universities_slug');
        });
    }

    public function down(): void
    {
        Schema::table('universities', function (Blueprint $table) {
            $table->dropIndex('idx_universities_slug');
            $table->dropUnique('universities_slug_unique');
            $table->dropColumn('slug');
        });
    }
};
