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
        if (\DB::getDriverName() === 'mysql') \DB::statement('SET FOREIGN_KEY_CHECKS=0');
        Schema::dropIfExists('payment_settings');
        if (\DB::getDriverName() === 'mysql') \DB::statement('SET FOREIGN_KEY_CHECKS=1');

        Schema::create('payment_settings', function (Blueprint $table) {
                $table->id();
                $table->string('service_name')->unique();
                $table->text('description')->nullable();
                $table->decimal('amount', 10, 2);
                $table->string('currency', 3)->default('ETB');
                $table->enum('status', ['active', 'inactive'])->default('active');
                $table->timestamps();
            });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('payment_settings');
    }
};
