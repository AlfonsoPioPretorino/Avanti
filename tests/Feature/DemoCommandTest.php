<?php

declare(strict_types=1);

use App\Models\User;

/*
 * `avanti:demo` (composer demo) drops every table with --fresh: it must refuse anything but APP_ENV=local,
 * so it can never wipe a test or production database. The suite itself runs with APP_ENV=testing.
 */

it('refuses to run outside APP_ENV=local and touches nothing', function () {
    User::factory()->create();

    $this->artisan('avanti:demo', ['--fresh' => true, '--force' => true])
        ->expectsOutputToContain('only runs with APP_ENV=local')
        ->assertFailed();

    expect(User::query()->count())->toBe(1);
});
