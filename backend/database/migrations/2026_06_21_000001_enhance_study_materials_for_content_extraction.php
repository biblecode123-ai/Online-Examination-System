<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('study_materials', function (Blueprint $table) {
            // Material type and external link support
            $table->enum('material_type', ['pdf', 'doc', 'docx', 'txt', 'image', 'video', 'youtube_link', 'other'])->default('pdf')->after('type');
            
            // YouTube specific
            $table->string('youtube_id')->nullable()->after('material_type');
            
            // External link support
            $table->string('material_url')->nullable()->after('file_path');
            
            // Video metadata
            $table->integer('video_duration')->nullable()->after('file_size');
            
            // Content extraction fields
            $table->longText('extracted_content')->nullable()->after('content');
            $table->longText('cleaned_content')->nullable()->after('extracted_content');
            $table->boolean('content_indexed')->default(false)->after('cleaned_content');
            $table->timestamp('indexed_at')->nullable()->after('content_indexed');
            
            // Engagement tracking
            $table->integer('total_study_time')->default(0)->after('view_count');
            
            // Indexes for search performance
            $table->index(['material_type', 'is_active']);
            $table->index('content_indexed');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('study_materials', function (Blueprint $table) {
            // Drop indexes if they exist
            try {
                $table->dropIndex(['material_type', 'is_active']);
            } catch (\Exception $e) {
                // Index might not exist
            }

            try {
                $table->dropIndex('content_indexed');
            } catch (\Exception $e) {
                // Index might not exist
            }

            // Drop columns if they exist
            $columnsToDrop = [
                'material_type',
                'youtube_id',
                'material_url',
                'video_duration',
                'extracted_content',
                'cleaned_content',
                'content_indexed',
                'indexed_at',
                'total_study_time',
            ];

            foreach ($columnsToDrop as $column) {
                if (Schema::hasColumn('study_materials', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};
