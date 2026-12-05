<?php

declare(strict_types=1);

use App\Actions\Rating\SubmitRating;
use App\Models\Shop;
use App\Models\ShopRating;
use App\Models\User;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Tests\Support\RatingFixtures;

/*
 * Two real MySQL connections ("mysql" = request 1, "second" = request 2): two customers rate the SAME shop
 * at the same time. Request 2 starts while request 1 holds the shop row lock: it must WAIT (here it gives up
 * after innodb_lock_wait_timeout = 1 s) and, retried after request 1 committed, succeed. The aggregate ends
 * with both ratings: count 2, average of the two (docs/09-RATINGS.md §9).
 */

beforeEach(function () {
    config(['database.connections.second' => config('database.connections.mysql')]);
    DB::purge('second');
    DB::connection('second')->statement('SET SESSION innodb_lock_wait_timeout = 1');

    $this->shop = RatingFixtures::shop();
    $this->first = User::factory()->create();
    $this->second = User::factory()->create();
    RatingFixtures::visit($this->shop, $this->first, now()->subDay()->utc()->toImmutable());
    RatingFixtures::visit($this->shop, $this->second, now()->subDay()->utc()->toImmutable());
});

afterEach(function () {
    DB::setDefaultConnection('mysql');
    DB::disconnect('second');
    $this->truncateTablesForAllConnections();
});

function onSecondRatingConnection(callable $callback): mixed
{
    DB::setDefaultConnection('second');

    try {
        return $callback();
    } finally {
        DB::setDefaultConnection('mysql');
    }
}

it('serialises two ratings of the same shop on the shop row lock and counts both', function () {
    $rate = fn (User $user, int $stars) => app(SubmitRating::class)->handle(
        User::query()->findOrFail($user->id),
        Shop::query()->findOrFail($this->shop->id),
        $stars,
        null,
    );

    $secondRequest = null;

    DB::listen(function (QueryExecuted $query) use ($rate, &$secondRequest) {
        // Request 1 has just locked the shop row (inside its transaction, nothing written yet).
        if ($secondRequest !== null || $query->connectionName !== 'mysql'
            || ! str_contains($query->sql, '`shops`') || ! str_contains($query->sql, 'for update')) {
            return;
        }

        $started = microtime(true);

        try {
            onSecondRatingConnection(fn () => $rate($this->second, 2));
            $secondRequest = ['outcome' => 'rated', 'waited' => microtime(true) - $started];
        } catch (QueryException $e) {
            $secondRequest = ['outcome' => (string) ($e->errorInfo[1] ?? $e->getCode()), 'waited' => microtime(true) - $started];
        }
    });

    $rate($this->first, 5);

    // Request 2 blocked on the shop lock until the lock wait timeout (MySQL error 1205).
    expect($secondRequest['outcome'])->toBe('1205')
        ->and($secondRequest['waited'])->toBeGreaterThan(0.9);

    // Retried after request 1 committed: accepted, and the aggregate includes both.
    onSecondRatingConnection(fn () => $rate($this->second, 2));

    $shop = $this->shop->fresh();

    expect(ShopRating::query()->withoutGlobalScopes()->count())->toBe(2)
        ->and($shop->rating_count)->toBe(2)
        ->and($shop->rating_avg)->toBe('3.50');
});
