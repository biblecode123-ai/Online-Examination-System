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
        if (!Schema::hasTable('passages')) {
            Schema::create('passages', function (Blueprint $table) {
                $table->id();
                $table->string('title')->nullable();
                $table->longText('content');
                $table->timestamps();
            });
        }

        Schema::table('questions', function (Blueprint $table) {
            if (!Schema::hasColumn('questions', 'passage_id')) {
                $table->unsignedBigInteger('passage_id')->nullable()->after('id');
                $table->foreign('passage_id')->references('id')->on('passages')->onDelete('set null');
            }
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::table('questions', function (Blueprint $table) {
            $table->dropForeign(['passage_id']);
            $table->dropColumn('passage_id');
        });

        Schema::dropIfExists('passages');
    }
};
