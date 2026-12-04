<?php

/*
 * Fast test bootstrap for local verification:
 *  - ofijan_audit_test has already been fully migrated (352 migrations).
 *  - RefreshDatabaseState::$migrated = true makes RefreshDatabase skip
 *    `migrate:fresh` and only wrap each test in a transaction.
 *  - The MySQL connection is chosen via CLI env vars when running phpunit:
 *      DB_CONNECTION=mysql DB_DATABASE=ofijan_audit_test \
 *      php vendor/phpunit/phpunit/phpunit --bootstrap tests/bootstrap-fast.php ...
 */

require __DIR__.'/../vendor/autoload.php';

\Illuminate\Foundation\Testing\RefreshDatabaseState::$migrated = true;
