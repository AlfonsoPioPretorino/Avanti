<?php

declare(strict_types=1);

use App\Actions\Inventory\RecordSale;
use App\Domain\Inventory\StockLedger;
use App\Models\Product;
use App\Models\Sale;
use App\Models\Shop;
use App\Models\ShopMember;
use App\Models\StockMovement;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/*
 * Two real MySQL connections ("mysql" = request 1, "second" = request 2) selling the LAST unit of a
 * product. Request 2 is started while request 1 holds the product row lock: it must WAIT (here it gives
 * up after innodb_lock_wait_timeout = 1 s) and, retried after request 1 committed, it must be refused.
 * The stock ends at exactly 0 and the ledger has one sale movement.
 */

beforeEach(function () {
    config(['database.connections.second' => config('database.connections.mysql')]);
    DB::purge('second');
    DB::connection('second')->statement('SET SESSION innodb_lock_wait_timeout = 1');

    $this->shop = Shop::factory()->active()->create();
    $this->seller = ShopMember::factory()->for($this->shop)->owner()->create();
    $this->product = Product::factory()->for($this->shop)->withStock(1)->create();
});

afterEach(function () {
    DB::setDefaultConnection('mysql');
    DB::disconnect('second');
    $this->truncateTablesForAllConnections();
});

function onSecondInventoryConnection(callable $callback): mixed
{
    DB::setDefaultConnection('second');

    try {
        return $callback();
    } finally {
        DB::setDefaultConnection('mysql');
    }
}

it('serialises two sales of the last unit: the second waits for the lock, then is refused', function () {
    $sell = fn () => app(RecordSale::class)->handle(
        ShopMember::query()->withoutGlobalScopes()->findOrFail($this->seller->id),
        ['lines' => [['product' => $this->product->ulid, 'quantity' => 1]]],
    );

    $secondRequest = null;

    DB::listen(function (QueryExecuted $query) use ($sell, &$secondRequest) {
        // Request 1 has just locked the product row (inside its transaction, nothing written yet).
        if ($secondRequest !== null || $query->connectionName !== 'mysql'
            || ! str_contains($query->sql, '`products`') || ! str_contains($query->sql, 'for update')) {
            return;
        }

        $started = microtime(true);

        try {
            onSecondInventoryConnection($sell);
            $secondRequest = ['outcome' => 'sold', 'waited' => microtime(true) - $started];
        } catch (QueryException $e) {
            $secondRequest = ['outcome' => (string) ($e->errorInfo[1] ?? $e->getCode()), 'waited' => microtime(true) - $started];
        }
    });

    $first = $sell();

    // Request 2 blocked on the product lock until the lock wait timeout (MySQL error 1205).
    expect($secondRequest['outcome'])->toBe('1205')
        ->and($secondRequest['waited'])->toBeGreaterThan(0.9);

    // Retried after request 1 committed: the product is sold out.
    try {
        onSecondInventoryConnection($sell);
        $this->fail('The second sale should have been refused.');
    } catch (ValidationException $e) {
        expect($e->errors())->toHaveKey('lines.0.quantity');
    }

    expect($this->product->fresh()->stock_quantity)->toBe(0)
        ->and(Sale::query()->count())->toBe(1)
        ->and(Sale::query()->first()->id)->toBe($first->id)
        ->and(StockMovement::query()->where('product_id', $this->product->id)->sum('quantity'))->toEqual(0);
});

it('refuses stock writes outside a database transaction', function () {
    expect(DB::transactionLevel())->toBe(0)
        ->and(fn () => app(StockLedger::class)->lock($this->product->id))->toThrow(LogicException::class);
});
