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
        Schema::dropIfExists('payments');
        if (\DB::getDriverName() === 'mysql') \DB::statement('SET FOREIGN_KEY_CHECKS=1');

        Schema::create('payments', function (Blueprint $table) {
                $table->id();
                $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
                $table->string('service_name');
                $table->decimal('amount', 10, 2);
                $table->string('currency', 3)->default('ETB');
                $table->string('transaction_reference')->unique();
                $table->string('chapa_tx_id')->nullable();
                $table->enum('payment_status', ['pending', 'completed', 'failed', 'cancelled'])->default('pending');
                $table->timestamp('paid_at')->nullable();
                $table->timestamps();

                // Index for faster queries
                $table->index('user_id');
                $table->index('transaction_reference');
                $table->index('payment_status');
            });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('payments');
    }
};
