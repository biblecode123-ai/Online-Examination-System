<?php
require 'vendor/autoload.php';
$app = require_once 'bootstrap/app.php';
$app->make('Illuminate\Contracts\Console\Kernel')->bootstrap();

use Illuminate\Support\Facades\DB;

try {
    $categories = DB::table('exam_categories')->get();
    echo "Found " . $categories->count() . " categories in production database." . PHP_EOL;
    foreach ($categories as $cat) {
        echo "ID: " . $cat->id . " | Name: '" . $cat->name . "'" . PHP_EOL;
    }
} catch (\Exception $e) {
    echo "Error: " . $e->getMessage() . PHP_EOL;
}
