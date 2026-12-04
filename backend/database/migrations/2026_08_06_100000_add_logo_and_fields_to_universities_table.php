<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('universities', function (Blueprint $table) {
            $table->string('logo')->nullable()->after('name_en');
            $table->string('cover_image')->nullable()->after('logo');
            $table->string('city')->nullable()->after('cover_image');
            $table->string('region')->nullable()->after('city');
            $table->string('address')->nullable()->after('region');
            $table->decimal('latitude', 10, 7)->nullable()->after('address');
            $table->decimal('longitude', 10, 7)->nullable()->after('latitude');
            $table->string('email')->nullable()->after('longitude');
            $table->string('phone')->nullable()->after('email');
            $table->string('short_name')->nullable()->after('phone');
            $table->text('description')->nullable()->after('short_name');
            $table->text('history')->nullable()->after('description');
            $table->text('mission')->nullable()->after('history');
            $table->text('vision')->nullable()->after('mission');
        });
    }

    public function down(): void
    {
        Schema::table('universities', function (Blueprint $table) {
            $table->dropColumn([
                'logo', 'cover_image', 'city', 'region', 'address',
                'latitude', 'longitude', 'email', 'phone', 'short_name',
                'description', 'history', 'mission', 'vision',
            ]);
        });
    }
};
