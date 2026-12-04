<?php

declare(strict_types=1);

use App\Actions\Inventory\AdjustStock;
use App\Actions\Inventory\CreateProduct;
use App\Actions\Inventory\LoadStock;
use App\Actions\Inventory\RecordSale;
use App\Actions\Inventory\ReturnSaleItem;
use App\Domain\Inventory\InsufficientStock;
use App\Domain\Inventory\StockLedger;
use App\Enums\StockMovementType;
use App\Models\Product;
use App\Models\Shop;
use App\Models\ShopMember;
use App\Models\StockMovement;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

beforeEach(function () {
    $this->shop = Shop::factory()->active()->create();
    $this->owner = ShopMember::factory()->for($this->shop)->owner()->create();
});

/** stock_quantity must always equal the sum of the product's ledger rows. */
function expectLedgerConsistent(Product $product): void
{
    $product->refresh();
    $movements = StockMovement::query()->withoutGlobalScopes()->where('product_id', $product->id)->orderBy('id')->get();

    expect((int) $movements->sum('quantity'))->toBe($product->stock_quantity);

    $running = 0;
    foreach ($movements as $movement) {
        $running += $movement->quantity;
        expect($movement->stock_after)->toBe($running)->and($movement->shop_id)->toBe($product->shop_id);
    }
}

it('keeps the stock equal to the ledger through loads, sales, returns and adjustments', function () {
    $product = app(CreateProduct::class)->handle($this->shop, ['name' => 'Shampoo', 'price' => '12,50', 'cost' => '6', 'initial_stock' => 10]);

    expect($product->stock_quantity)->toBe(10);
    expectLedgerConsistent($product);

    app(LoadStock::class)->handle($product, ['quantity' => 5]);
    $sale = app(RecordSale::class)->handle($this->owner, ['lines' => [['product' => $product->ulid, 'quantity' => 4]]]);
    app(ReturnSaleItem::class)->handle($sale->items()->firstOrFail(), ['quantity' => 1]);
    app(AdjustStock::class)->handle($product, ['counted' => 9, 'note' => 'Inventario']);

    $types = StockMovement::query()->where('product_id', $product->id)->orderBy('id')->pluck('type')->map->value->all();

    expect($product->fresh()->stock_quantity)->toBe(9)
        ->and($types)->toBe(['load', 'load', 'sale', 'return', 'adjustment']);
    expectLedgerConsistent($product);
});

it('refuses a movement that would make the stock negative and writes nothing', function () {
    $product = Product::factory()->for($this->shop)->withStock(2)->create();
    $ledger = app(StockLedger::class);

    expect(fn () => DB::transaction(fn () => $ledger->record($ledger->lock($product->id), StockMovementType::Adjustment, -3)))
        ->toThrow(InsufficientStock::class);

    expect($product->fresh()->stock_quantity)->toBe(2)
        ->and(StockMovement::query()->where('product_id', $product->id)->count())->toBe(1);
});

it('lets the stock reach exactly zero', function () {
    $product = Product::factory()->for($this->shop)->withStock(2)->create();

    app(AdjustStock::class)->handle($product, ['counted' => 0, 'note' => 'Rotti']);

    expect($product->fresh()->stock_quantity)->toBe(0);
    expectLedgerConsistent($product);
});

it('refuses zero-quantity movements', function () {
    $product = Product::factory()->for($this->shop)->withStock(1)->create();
    $ledger = app(StockLedger::class);

    expect(fn () => DB::transaction(fn () => $ledger->record($ledger->lock($product->id), StockMovementType::Load, 0)))
        ->toThrow(LogicException::class);
});

it('never updates or deletes ledger rows', function () {
    $product = Product::factory()->for($this->shop)->withStock(3)->create();
    $movement = StockMovement::query()->where('product_id', $product->id)->firstOrFail();

    expect(fn () => $movement->forceFill(['quantity' => 99])->save())->toThrow(LogicException::class)
        ->and(fn () => $movement->delete())->toThrow(LogicException::class)
        ->and($movement->fresh()->quantity)->toBe(3);
});

it('has an unsigned stock column as a last safety net', function () {
    $product = Product::factory()->for($this->shop)->create();

    expect(fn () => DB::table('products')->where('id', $product->id)->update(['stock_quantity' => -1]))
        ->toThrow(QueryException::class);
});

it('rolls back the whole sale when one line has not enough stock', function () {
    $plenty = Product::factory()->for($this->shop)->withStock(10)->create();
    $scarce = Product::factory()->for($this->shop)->withStock(1)->create(['name' => 'Cera opaca']);

    try {
        app(RecordSale::class)->handle($this->owner, ['lines' => [
            ['product' => $plenty->ulid, 'quantity' => 2],
            ['product' => $scarce->ulid, 'quantity' => 2],
        ]]);
        $this->fail('Expected a validation error.');
    } catch (ValidationException $e) {
        expect($e->errors())->toHaveKey('lines.1.quantity')
            ->and($e->errors()['lines.1.quantity'][0])->toContain('Cera opaca')->toContain('1 pezzo');
    }

    expect($plenty->fresh()->stock_quantity)->toBe(10)
        ->and($scarce->fresh()->stock_quantity)->toBe(1)
        ->and(DB::table('sales')->count())->toBe(0)
        ->and(DB::table('sale_items')->count())->toBe(0);
    expectLedgerConsistent($plenty);
});
