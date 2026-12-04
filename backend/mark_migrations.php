<?php

use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

define('LARAVEL_START', microtime(true));

require __DIR__.'/vendor/autoload.php';
$app = require_once __DIR__.'/bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Console\Kernel::class);
$kernel->bootstrap();

// Ensure the migrations table exists before we query it
if (!Schema::hasTable('migrations')) {
    echo "Creating migrations table...\n";
    Artisan::call('migrate:install');
}

$files = glob(__DIR__.'/database/migrations/*.php');
if ($files === false) {
    fwrite(STDERR, "No migration files found.\n");
    exit(1);
}

$marked = 0;
$skipped = 0;

foreach ($files as $file) {
    $migration = basename($file, '.php');
    $recorded = DB::table('migrations')->where('migration', $migration)->exists();
    if ($recorded) {
        continue;
    }

    // Extract table names referenced by the migration.
    $content = file_get_contents($file);
    $tables = [];

    // Schema::create('table', ...) and Schema::table('table', ...)
    if (preg_match_all("/Schema::(?:create|table|dropIfExists|drop)\('([^']+)'/", $content, $m1)) {
        $tables = array_merge($tables, $m1[1]);
    }
    // Schema::rename('old', 'new')  -> reference the new name
    if (preg_match_all("/Schema::rename\('([^']+)', '([^']+)'/", $content, $m2)) {
        $tables = array_merge($tables, $m2[2]);
    }
    // DB::statement('... create table ...') style raw migrations
    if (preg_match_all('/CREATE\s+TABLE[^`\'(]*[`\'"]?([a-zA-Z_][a-zA-Z0-9_]*)[`\'"]?\s*\(/i', $content, $m3)) {
        $tables = array_merge($tables, $m3[1]);
    }

    $tables = array_values(array_unique(array_filter($tables)));
    if (empty($tables)) {
        // Can't infer target tables (e.g. pure data migrations).
        $skipped++;
        echo "skip {$migration} (no tables referenced)\n";
        continue;
    }

    // A migration is considered already applied only if EVERY table it
    // references already exists in the database.
    $allExist = true;
    foreach ($tables as $table) {
        if (!Schema::hasTable($table)) {
            $allExist = false;
            break;
        }
    }

    if ($allExist) {
        DB::table('migrations')->insert([
            'migration' => $migration,
            'batch' => 99,
        ]);
        $marked++;
        echo "mark  {$migration}\n";
    } else {
        $skipped++;
        echo "keep  {$migration} (missing: "
            . implode(', ', array_values(array_filter($tables, fn ($t) => !Schema::hasTable($t))))
            . ")\n";
    }
}

echo "Marked {$marked} existing-table migrations as done. {$skipped} left for 'php artisan migrate'.\n";
