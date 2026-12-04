<?php

require 'vendor/autoload.php';
$app = require_once 'bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use Illuminate\Support\Facades\DB;

$exams = DB::table('exams')->whereNull('academic_year')->orWhere('academic_year', '')->get(['id', 'exam_title']);
foreach ($exams as $exam) {
    echo $exam->id . ': ' . $exam->exam_title . PHP_EOL;
}
