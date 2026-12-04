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
        Schema::dropIfExists('instructions');
        Schema::create('instructions', function (Blueprint $table) {
            $table->id();
            $table->longText('content');
            $table->enum('type', ['global', 'exam', 'passage', 'group', 'question']);
            $table->string('context_type')->nullable(); // Polymorphic model name
            $table->unsignedBigInteger('context_id')->nullable(); // Polymorphic ID
            $table->integer('order_index')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            
            $table->index(['context_type', 'context_id']);
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::dropIfExists('instructions');
    }
};
