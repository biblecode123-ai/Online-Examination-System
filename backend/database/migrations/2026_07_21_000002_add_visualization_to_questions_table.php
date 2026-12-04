<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up()
    {
        Schema::table('questions', function (Blueprint $table) {
            $table->string('visualization_type')->nullable()->after('explanation');
            $table->json('visualization_data')->nullable()->after('visualization_type');
            $table->text('visualization_image_prompt')->nullable()->after('visualization_data');
            $table->boolean('visualization_generated')->default(false)->after('visualization_image_prompt');
        });
    }

    public function down()
    {
        Schema::table('questions', function (Blueprint $table) {
            $table->dropColumn([
                'visualization_type',
                'visualization_data',
                'visualization_image_prompt',
                'visualization_generated',
            ]);
        });
    }
};
