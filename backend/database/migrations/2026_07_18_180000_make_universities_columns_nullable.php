<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE `universities` MODIFY `name_am` VARCHAR(255) NULL');
        DB::statement('ALTER TABLE `universities` MODIFY `institution_type` ENUM(\'Public\',\'Private\') NULL');
        DB::statement('ALTER TABLE `universities` MODIFY `distance_from_aa_km` INT NULL');
        DB::statement('ALTER TABLE `universities` MODIFY `restroom_condition` TEXT NULL');
        DB::statement('ALTER TABLE `universities` MODIFY `weather_description` TEXT NULL');
        DB::statement('ALTER TABLE `universities` MODIFY `cafe_quality_info` TEXT NULL');
        DB::statement('ALTER TABLE `universities` MODIFY `utilities_status` TEXT NULL');
        DB::statement('ALTER TABLE `universities` MODIFY `cost_of_living_index` ENUM(\'Low\',\'Medium\',\'High\') NULL');
        DB::statement('ALTER TABLE `universities` MODIFY `generation` INT NULL');
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE `universities` MODIFY `name_am` VARCHAR(255) NOT NULL');
        DB::statement('ALTER TABLE `universities` MODIFY `institution_type` ENUM(\'Public\',\'Private\') NOT NULL');
        DB::statement('ALTER TABLE `universities` MODIFY `distance_from_aa_km` INT NOT NULL');
        DB::statement('ALTER TABLE `universities` MODIFY `restroom_condition` TEXT NOT NULL');
        DB::statement('ALTER TABLE `universities` MODIFY `weather_description` TEXT NOT NULL');
        DB::statement('ALTER TABLE `universities` MODIFY `cafe_quality_info` TEXT NOT NULL');
        DB::statement('ALTER TABLE `universities` MODIFY `utilities_status` TEXT NOT NULL');
        DB::statement('ALTER TABLE `universities` MODIFY `cost_of_living_index` ENUM(\'Low\',\'Medium\',\'High\') NOT NULL');
        DB::statement('ALTER TABLE `universities` MODIFY `generation` INT NOT NULL');
    }
};
