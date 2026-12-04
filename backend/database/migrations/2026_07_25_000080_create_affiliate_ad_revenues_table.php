<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('affiliate_ad_revenues', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->uuid('promoter_id');
            $table->date('revenue_date');
            $table->integer('page_views')->default(0);
            $table->decimal('rpm', 10, 4)->default(0); // Revenue Per Mille (read from settings)
            $table->decimal('estimated_revenue', 12, 2)->default(0);
            $table->decimal('commission_rate', 5, 2)->default(50); // percentage
            $table->decimal('commission_amount', 12, 2)->default(0);
            $table->string('currency', 3)->default('ETB');
            $table->timestamps();

            $table->foreign('promoter_id')->references('id')->on('affiliate_promoters')->cascadeOnDelete();
            $table->unique(['promoter_id', 'user_id', 'revenue_date']);
            $table->index(['promoter_id', 'revenue_date']);
            $table->index('revenue_date');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('affiliate_ad_revenues');
    }
};
