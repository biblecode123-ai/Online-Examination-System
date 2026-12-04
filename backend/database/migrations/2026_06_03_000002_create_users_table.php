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
        Schema::create('users', function (Blueprint $table) {
            $table->id(); // bigint PK, auto increment
            $table->string('name'); // Full name
            $table->string('email')->unique(); // Unique email
            $table->string('password'); // Hashed password
            $table->enum('role', ['admin','encoder','student']); // User role
            $table->string('telegram_username')->nullable(); // Optional Telegram username
            $table->string('telegram_chat_id')->nullable(); // Optional Telegram chat ID
            $table->timestamps(); // created_at and updated_at
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('users');
    }
};