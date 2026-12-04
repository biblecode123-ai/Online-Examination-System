<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::table('question_groups', function (Blueprint $table) {
            $table->string('heading_style')->default('section');
            $table->string('numbering_style')->default('arabic');
            $table->foreignId('passage_id')->nullable()->constrained('passages')->onDelete('set null');
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::table('question_groups', function (Blueprint $table) {
            $table->dropForeign(['passage_id']);
            $table->dropColumn(['heading_style', 'numbering_style', 'passage_id']);
        });
    }
};
