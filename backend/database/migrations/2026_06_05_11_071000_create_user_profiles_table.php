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
        Schema::create('user_profiles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained('users')->onDelete('cascade');
            $table->text('cv_data')->nullable();
            $table->json('job_preferences')->nullable();
            $table->string('phone_number', 20)->nullable();
            $table->string('telegram_link_code', 255)->nullable();
            $table->timestamps();
        });

        // Move data from users table to user_profiles
        $selectColumns = ['id as user_id', 'created_at', 'updated_at'];
        
        // Only select columns that actually exist in users table
        if (Schema::hasColumn('users', 'cv_data')) {
            $selectColumns[] = 'cv_data';
        }
        if (Schema::hasColumn('users', 'job_preferences')) {
            $selectColumns[] = 'job_preferences';
        }
        if (Schema::hasColumn('users', 'phone_number')) {
            $selectColumns[] = 'phone_number';
        }
        if (Schema::hasColumn('users', 'telegram_link_code')) {
            $selectColumns[] = 'telegram_link_code';
        }

        $userData = \DB::table('users')->select($selectColumns)->get();
        
        if ($userData->isNotEmpty()) {
            $insertColumns = ['user_id', 'created_at', 'updated_at'];
            if (in_array('cv_data', $selectColumns)) $insertColumns[] = 'cv_data';
            if (in_array('job_preferences', $selectColumns)) $insertColumns[] = 'job_preferences';
            if (in_array('phone_number', $selectColumns)) $insertColumns[] = 'phone_number';
            if (in_array('telegram_link_code', $selectColumns)) $insertColumns[] = 'telegram_link_code';

            \DB::table('user_profiles')->insert(
                $userData->map(function ($user) use ($insertColumns, $selectColumns) {
                    $data = [
                        'user_id' => $user->user_id,
                        'created_at' => $user->created_at,
                        'updated_at' => $user->updated_at,
                    ];
                    
                    if (in_array('cv_data', $selectColumns)) $data['cv_data'] = $user->cv_data;
                    if (in_array('job_preferences', $selectColumns)) $data['job_preferences'] = $user->job_preferences;
                    if (in_array('phone_number', $selectColumns)) $data['phone_number'] = $user->phone_number;
                    if (in_array('telegram_link_code', $selectColumns)) $data['telegram_link_code'] = $user->telegram_link_code;
                    
                    return $data;
                })->toArray()
            );
        }

        // Remove columns from users table
        $columnsToDrop = [];
        if (Schema::hasColumn('users', 'cv_data')) $columnsToDrop[] = 'cv_data';
        if (Schema::hasColumn('users', 'job_preferences')) $columnsToDrop[] = 'job_preferences';
        if (Schema::hasColumn('users', 'phone_number')) $columnsToDrop[] = 'phone_number';
        if (Schema::hasColumn('users', 'telegram_link_code')) $columnsToDrop[] = 'telegram_link_code';
        
        if (!empty($columnsToDrop)) {
            Schema::table('users', function (Blueprint $table) use ($columnsToDrop) {
                $table->dropColumn($columnsToDrop);
            });
        }
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        // Add columns back to users table
        Schema::table('users', function (Blueprint $table) {
            $table->text('cv_data')->nullable();
            $table->json('job_preferences')->nullable();
            $table->string('phone_number', 20)->nullable();
            $table->string('telegram_link_code', 255)->nullable();
        });

        // Move data back to users table
        \DB::table('users')
            ->join('user_profiles', 'users.id', '=', 'user_profiles.user_id')
            ->update([
                'users.cv_data' => \DB::raw('user_profiles.cv_data'),
                'users.job_preferences' => \DB::raw('user_profiles.job_preferences'),
                'users.phone_number' => \DB::raw('user_profiles.phone_number'),
                'users.telegram_link_code' => \DB::raw('user_profiles.telegram_link_code')
            ]);

        Schema::dropIfExists('user_profiles');
    }
};
