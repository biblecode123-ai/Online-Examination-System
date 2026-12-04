<?php

require 'vendor/autoload.php';
$app = require_once 'bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use Illuminate\Support\Facades\DB;

$questions = DB::table('questions')->limit(2)->get();
echo "Questions structure:\n";
print_r($questions->toArray());

$exams = DB::table('exams')->limit(2)->get();
echo "Exams structure:\n";
print_r($exams->toArray());
