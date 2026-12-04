<?php

declare(strict_types=1);

namespace App\Console\Commands;

use Database\Seeders\DemoSeeder;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Local demo data in one step (also `composer demo`). With --fresh: drops every table, migrates, runs
 * the default seeders (categories + Super Admin) and DemoSeeder. Refused outside APP_ENV=local, and on a
 * database whose name ends in "_testing" (no .env.testing exists: a stray --env=testing would otherwise
 * point at the dev database; see CLAUDE.md).
 */
#[Signature('avanti:demo {--fresh : Drop all tables and migrate first (everything in the database is lost)} {--force : Do not ask for confirmation}')]
#[Description('Local only: (re)build the demo data, optionally on a freshly migrated database')]
class DemoCommand extends Command
{
    public function handle(): int
    {
        $database = (string) DB::connection()->getDatabaseName();

        if (! app()->environment('local')) {
            $this->components->error('avanti:demo only runs with APP_ENV=local (current: '.app()->environment().').');

            return self::FAILURE;
        }

        if (str_ends_with($database, '_testing')) {
            $this->components->error("Refusing to touch the test database \"{$database}\".");

            return self::FAILURE;
        }

        if ($this->option('fresh')) {
            if (! $this->option('force') && ! $this->confirm("Drop ALL tables of \"{$database}\" and rebuild the demo data?", true)) {
                return self::FAILURE;
            }

            $this->call('migrate:fresh', ['--seed' => true, '--force' => true]);
        }

        $this->call('db:seed', ['--class' => DemoSeeder::class, '--force' => true]);

        return self::SUCCESS;
    }
}
