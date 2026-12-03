<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/*
|--------------------------------------------------------------------------
| Test Case
|--------------------------------------------------------------------------
|
| Feature tests boot the app and run against MySQL `avanti_testing` (see phpunit.xml),
| wrapped in a transaction by RefreshDatabase. Unit tests also extend Tests\TestCase so
| Laravel helpers (config, Carbon, __()) are available, but don't touch the database.
|
*/

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->in('Feature');

pest()->extend(TestCase::class)
    ->in('Unit');

// Real concurrency (two DB connections, committed data): truncation instead of transactions, and the
// tables are truncated again after each test so suites running later start from an empty database.
pest()->extend(TestCase::class)
    ->use(DatabaseTruncation::class)
    ->in('Concurrency');
