<?php

require 'vendor/autoload.php';
$app = require_once 'bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use Illuminate\Support\Facades\DB;

$questionsCount = DB::table('questions')->whereNull('explanation')->count();
echo 'Questions missing explanation: ' . $questionsCount . PHP_EOL;

$examsCount = DB::table('exams')->whereNull('academic_year')->orWhere('academic_year', '')->count();
echo 'Exams missing academic_year: ' . $examsCount . PHP_EOL;
