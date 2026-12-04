<?php

namespace Database\Seeders;

use App\Models\College;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Seeds Madda Walabu University (MWU) colleges and schools into `colleges`.
 */
class CollegeSeeder extends Seeder
{
    /**
     * Canonical list of MWU colleges and schools mapped by name => abbreviation.
     *
     * @var array<string, string>
     */
    public const COLLEGES = [
        // Colleges
        'College of Agriculture and Natural Resources' => 'CANR',
        'College of Business and Economics' => 'CBE',
        'College of Computing' => 'COMP',
        'College of Education and Behavioral Sciences' => 'CEBS',
        'College of Engineering' => 'ENG',
        'College of Natural and Computational Sciences' => 'CNCS',
        'College of Social Sciences and Humanities' => 'CSSH',

        // Schools
        'School of Health Sciences' => 'SHS',
        'School of Medicine' => 'SOM',
        'School of Law' => 'SOL',
    ];

    public function run(): void
    {
        DB::transaction(function (): void {
            foreach (self::COLLEGES as $name => $abbreviation) {
                $college = College::withTrashed()->firstOrNew(['name' => $name]);
                $college->abbreviation = $abbreviation;
                $college->deleted_at = null;
                $college->save();
            }
        });

        $this->command?->info('Seeded ' . count(self::COLLEGES) . ' Madda Walabu University colleges and schools.');
    }
}
