<?php

declare(strict_types=1);

use App\Actions\Inventory\AdjustStock;
use App\Actions\Inventory\CreateProduct;
use App\Actions\Inventory\DeleteProduct;
use App\Actions\Inventory\LoadStock;
use App\Actions\Inventory\RecordSale;
use App\Actions\Inventory\ReturnSaleItem;
use App\Actions\Inventory\UpdateProduct;
use App\Domain\Tenancy\ImpersonatedOwnerMembership;
use App\Enums\PaymentMethod;
use App\Enums\StockMovementType;
use App\Models\Appointment;
use App\Models\Customer;
use App\Models\Product;
use App\Models\Shop;
use App\Models\ShopMember;
use App\Models\StockMovement;
use App\Models\User;
use Illuminate\Validation\ValidationException;

beforeEach(function () {
    $this->shop = Shop::factory()->active()->create();
    $this->owner = ShopMember::factory()->for($this->shop)->owner()->create();
    $this->staff = ShopMember::factory()->for($this->shop)->staff()->create();

    $this->otherShop = Shop::factory()->active()->create();
});

/**
 * @return array<string, list<string>>
 */
function inventoryErrors(callable $callback): array
{
    try {
        $callback();
    } catch (ValidationException $e) {
        return $e->errors();
    }

    throw new RuntimeException('Expected a ValidationException.');
}

describe('products', function () {
    it('creates a product with money in cents and the initial stock as a load at the product cost', function () {
        $product = app(CreateProduct::class)->handle($this->shop, [
            'name' => '  Olio da barba ', 'category' => 'Barba', 'sku' => 'OB-50', 'barcode' => '8001234567890',
            'price' => '1.234,56', 'cost' => '7,5', 'vat_rate' => '10', 'low_stock_threshold' => '3', 'initial_stock' => '12',
        ], $this->owner->user);

        $movement = StockMovement::query()->where('product_id', $product->id)->sole();

        expect($product)->name->toBe('Olio da barba')->price_cents->toBe(123456)->cost_cents->toBe(750)
            ->vat_rate->toBe('10.00')->low_stock_threshold->toBe(3)->stock_quantity->toBe(12)
            ->and($movement)->type->toBe(StockMovementType::Load)->quantity->toBe(12)->unit_cost_cents->toBe(750)
            ->created_by_user_id->toBe($this->owner->user_id);
    });

    it('creates no movement without an initial stock', function () {
        $product = app(CreateProduct::class)->handle($this->shop, ['name' => 'Lacca', 'price' => '9']);

        expect($product->stock_quantity)->toBe(0)
            ->and(StockMovement::query()->where('product_id', $product->id)->exists())->toBeFalse()
            ->and($product->cost_cents)->toBeNull();
    });

    it('validates the product form', function (array $input, string $field) {
        expect(inventoryErrors(fn () => app(CreateProduct::class)->handle($this->shop, $input + ['name' => 'X', 'price' => '10'])))
            ->toHaveKey($field);
    })->with([
        'missing name' => [['name' => ''], 'name'],
        'missing price' => [['price' => ''], 'price'],
        'ambiguous price' => [['price' => '12.50'], 'price'],
        'price too high' => [['price' => '10.000,01'], 'price'],
        'bad cost' => [['cost' => 'gratis'], 'cost'],
        'bad vat' => [['vat_rate' => '7'], 'vat_rate'],
        'negative threshold' => [['low_stock_threshold' => '-1'], 'low_stock_threshold'],
        'negative initial stock' => [['initial_stock' => '-2'], 'initial_stock'],
        'barcode with spaces' => [['barcode' => '800 123'], 'barcode'],
    ]);

    it('keeps SKU and barcode unique per shop only', function () {
        Product::factory()->for($this->shop)->create(['sku' => 'AB-1', 'barcode' => '123']);
        Product::factory()->for($this->otherShop)->create(['sku' => 'AB-2', 'barcode' => '456']);

        expect(inventoryErrors(fn () => app(CreateProduct::class)->handle($this->shop, ['name' => 'X', 'price' => '1', 'sku' => 'AB-1', 'barcode' => '123'])))
            ->toHaveKeys(['sku', 'barcode']);

        $product = app(CreateProduct::class)->handle($this->shop, ['name' => 'X', 'price' => '1', 'sku' => 'AB-2', 'barcode' => '456']);
        expect($product->sku)->toBe('AB-2');
    });

    it('updates the details but never the stock', function () {
        $product = Product::factory()->for($this->shop)->withStock(4)->create(['sku' => 'S-1']);

        app(UpdateProduct::class)->handle($product, ['name' => 'Nuovo nome', 'price' => '20', 'sku' => 'S-1', 'initial_stock' => 99]);

        expect($product->fresh())->name->toBe('Nuovo nome')->price_cents->toBe(2000)->stock_quantity->toBe(4);
    });

    it('archives a product, freeing its codes and keeping its history', function () {
        $product = Product::factory()->for($this->shop)->withStock(2)->create(['sku' => 'S-1', 'barcode' => '999']);

        app(DeleteProduct::class)->handle($product);

        expect(Product::query()->find($product->id))->toBeNull()
            ->and(Product::withTrashed()->find($product->id))->sku->toBeNull()->barcode->toBeNull()->is_active->toBeFalse()
            ->and(StockMovement::query()->where('product_id', $product->id)->count())->toBe(1);

        expect(app(CreateProduct::class)->handle($this->shop, ['name' => 'Y', 'price' => '1', 'sku' => 'S-1', 'barcode' => '999'])->sku)->toBe('S-1');
    });
});

describe('stock', function () {
    it('loads stock with the product cost unless another unit cost is given', function () {
        $product = Product::factory()->for($this->shop)->create(['cost_cents' => 500]);

        $first = app(LoadStock::class)->handle($product, ['quantity' => 3, 'note' => ' DDT 12 '], $this->owner->user);
        $second = app(LoadStock::class)->handle($product, ['quantity' => '2', 'unit_cost' => '4,20']);

        expect($first)->unit_cost_cents->toBe(500)->note->toBe('DDT 12')->stock_after->toBe(3)
            ->and($second)->unit_cost_cents->toBe(420)->stock_after->toBe(5)
            ->and($product->fresh()->stock_quantity)->toBe(5);
    });

    it('validates loads', function (array $input, string $field) {
        $product = Product::factory()->for($this->shop)->create();

        expect(inventoryErrors(fn () => app(LoadStock::class)->handle($product, $input)))->toHaveKey($field)
            ->and($product->fresh()->stock_quantity)->toBe(0);
    })->with([
        'zero' => [['quantity' => 0], 'quantity'],
        'negative' => [['quantity' => -5], 'quantity'],
        'too many' => [['quantity' => 100000], 'quantity'],
        'bad cost' => [['quantity' => 1, 'unit_cost' => 'abc'], 'unit_cost'],
    ]);

    it('adjusts to the counted quantity, up or down, with a reason', function () {
        $product = Product::factory()->for($this->shop)->withStock(10)->create();

        $down = app(AdjustStock::class)->handle($product, ['counted' => 7, 'note' => 'Due rotti, uno omaggio']);
        $up = app(AdjustStock::class)->handle($product, ['counted' => '8', 'note' => 'Ritrovato']);

        expect($down)->type->toBe(StockMovementType::Adjustment)->quantity->toBe(-3)->stock_after->toBe(7)
            ->and($up->quantity)->toBe(1)
            ->and($product->fresh()->stock_quantity)->toBe(8);
    });

    it('refuses an adjustment that changes nothing, has no reason or a negative count', function () {
        $product = Product::factory()->for($this->shop)->withStock(5)->create();

        expect(inventoryErrors(fn () => app(AdjustStock::class)->handle($product, ['counted' => 5, 'note' => 'x'])))->toHaveKey('counted')
            ->and(inventoryErrors(fn () => app(AdjustStock::class)->handle($product, ['counted' => 3, 'note' => ' '])))->toHaveKey('note')
            ->and(inventoryErrors(fn () => app(AdjustStock::class)->handle($product, ['counted' => -1, 'note' => 'x'])))->toHaveKey('counted')
            ->and($product->fresh()->stock_quantity)->toBe(5);
    });
});

describe('sales', function () {
    beforeEach(function () {
        $this->shampoo = Product::factory()->for($this->shop)->withStock(10)->create(['name' => 'Shampoo', 'sku' => 'SH-1', 'price_cents' => 1250, 'vat_rate' => '22.00']);
        $this->wax = Product::factory()->for($this->shop)->withStock(3)->create(['name' => 'Cera', 'price_cents' => 900]);
        $this->customer = Customer::factory()->for($this->shop)->create();
    });

    it('records a sale with snapshot lines, total and stock movements', function () {
        $sale = app(RecordSale::class)->handle($this->staff, [
            'lines' => [['product' => $this->shampoo->ulid, 'quantity' => 2], ['product' => $this->wax->ulid, 'quantity' => 1]],
            'customer' => $this->customer->ulid,
            'payment_method' => 'card',
            'note' => ' Regalo ',
        ], $this->staff->user);

        $this->shampoo->update(['name' => 'Shampoo rinominato', 'price_cents' => 9999]);

        $items = $sale->items()->orderBy('id')->get();

        expect($sale)->total_cents->toBe(3400)->shop_member_id->toBe($this->staff->id)->customer_id->toBe($this->customer->id)
            ->payment_method->toBe(PaymentMethod::Card)->note->toBe('Regalo')->created_by_user_id->toBe($this->staff->user_id)
            ->and($items[0])->product_name->toBe('Shampoo')->sku->toBe('SH-1')->unit_price_cents->toBe(1250)->vat_rate->toBe('22.00')
            ->quantity->toBe(2)->line_total_cents->toBe(2500)
            ->and($this->shampoo->fresh()->stock_quantity)->toBe(8)
            ->and($this->wax->fresh()->stock_quantity)->toBe(2)
            ->and(StockMovement::query()->where('sale_item_id', $items[0]->id)->sole())->type->toBe(StockMovementType::Sale)->quantity->toBe(-2);
    });

    it('merges repeated products into one line', function () {
        $sale = app(RecordSale::class)->handle($this->owner, ['lines' => [
            ['product' => $this->wax->ulid, 'quantity' => 1],
            ['product' => $this->wax->ulid, 'quantity' => 2],
        ]]);

        expect($sale->items()->sole()->quantity)->toBe(3)
            ->and($this->wax->fresh()->stock_quantity)->toBe(0);
    });

    it('refuses selling more than the stock (stock never negative)', function () {
        $errors = inventoryErrors(fn () => app(RecordSale::class)->handle($this->owner, ['lines' => [['product' => $this->wax->ulid, 'quantity' => 4]]]));

        expect($errors['lines.0.quantity'][0])->toBe('Di Cera sono disponibili solo 3 pezzi.')
            ->and($this->wax->fresh()->stock_quantity)->toBe(3);
    });

    it('refuses products of another shop, archived or not on sale', function () {
        $foreign = Product::factory()->for($this->otherShop)->withStock(5)->create();
        $inactive = Product::factory()->for($this->shop)->inactive()->withStock(5)->create();
        $archived = Product::factory()->for($this->shop)->withStock(5)->create();
        $archived->delete();

        foreach ([$foreign, $inactive, $archived] as $product) {
            expect(inventoryErrors(fn () => app(RecordSale::class)->handle($this->owner, ['lines' => [['product' => $product->ulid, 'quantity' => 1]]])))
                ->toHaveKey('lines.0.product');
        }

        expect($foreign->fresh()->stock_quantity)->toBe(5);
    });

    it('validates lines, quantities and the payment method', function (array $input, string $field) {
        expect(inventoryErrors(fn () => app(RecordSale::class)->handle($this->owner, $input)))->toHaveKey($field);
    })->with([
        'no lines' => [['lines' => []], 'lines'],
        'zero quantity' => [['lines' => [['product' => 'x', 'quantity' => 0]]], 'lines.0.quantity'],
        'too many units' => [['lines' => [['product' => 'x', 'quantity' => 1000]]], 'lines.0.quantity'],
        'unknown payment method' => [['lines' => [['product' => 'x', 'quantity' => 1]], 'payment_method' => 'bitcoin'], 'payment_method'],
    ]);

    it('refuses a customer of another shop or a deleted one', function () {
        $foreign = Customer::factory()->for($this->otherShop)->create();
        $deleted = Customer::factory()->for($this->shop)->create();
        $deleted->delete();

        foreach ([$foreign, $deleted] as $customer) {
            expect(inventoryErrors(fn () => app(RecordSale::class)->handle($this->owner, [
                'lines' => [['product' => $this->wax->ulid, 'quantity' => 1]], 'customer' => $customer->ulid,
            ])))->toHaveKey('customer');
        }

        expect($this->wax->fresh()->stock_quantity)->toBe(3);
    });

    it('links an appointment of the shop and takes its customer', function () {
        $appointment = Appointment::factory()->forMember($this->owner)->create(['customer_id' => $this->customer->id]);

        $sale = app(RecordSale::class)->handle($this->owner, [
            'lines' => [['product' => $this->wax->ulid, 'quantity' => 1]], 'appointment' => $appointment->ulid,
        ]);

        expect($sale)->appointment_id->toBe($appointment->id)->customer_id->toBe($this->customer->id);
    });

    it('refuses an appointment of another shop, of another customer, or not visible to the staff member', function () {
        $foreign = Appointment::factory()->forMember(ShopMember::factory()->for($this->otherShop)->create())->create();
        $otherCustomers = Appointment::factory()->forMember($this->staff)->create();
        $colleagues = Appointment::factory()->forMember($this->owner)->create();

        $sell = fn (ShopMember $seller, Appointment $appointment, ?Customer $customer = null) => inventoryErrors(fn () => app(RecordSale::class)->handle($seller, [
            'lines' => [['product' => $this->wax->ulid, 'quantity' => 1]],
            'appointment' => $appointment->ulid,
            'customer' => $customer?->ulid,
        ]));

        expect($sell($this->owner, $foreign))->toHaveKey('appointment')
            ->and($sell($this->staff, $otherCustomers, $this->customer)['appointment'][0])->toBe(__('inventory.validation.appointment_customer_mismatch'))
            ->and($sell($this->staff, $colleagues))->toHaveKey('appointment')
            ->and($this->wax->fresh()->stock_quantity)->toBe(3);
    });

    it('records an impersonating Super Admin sale without a seller', function () {
        $admin = User::factory()->create(['is_super_admin' => true]);

        $sale = app(RecordSale::class)->handle(ImpersonatedOwnerMembership::for($admin, $this->shop), [
            'lines' => [['product' => $this->wax->ulid, 'quantity' => 1]],
        ], $admin);

        expect($sale->shop_member_id)->toBeNull()->and($sale->created_by_user_id)->toBe($admin->id);
    });
});

describe('returns', function () {
    beforeEach(function () {
        $this->product = Product::factory()->for($this->shop)->withStock(5)->create(['price_cents' => 1000]);
        $this->sale = app(RecordSale::class)->handle($this->owner, ['lines' => [['product' => $this->product->ulid, 'quantity' => 3]]]);
        $this->item = $this->sale->items()->sole();
    });

    it('puts returned units back in stock with a return movement linked to the line', function () {
        $movement = app(ReturnSaleItem::class)->handle($this->item, ['quantity' => 2, 'note' => 'Difettoso'], $this->owner->user);

        expect($movement)->type->toBe(StockMovementType::Return)->quantity->toBe(2)->sale_item_id->toBe($this->item->id)
            ->note->toBe('Difettoso')->stock_after->toBe(4)
            ->and($this->item->fresh()->returned_quantity)->toBe(2)
            ->and($this->sale->fresh()->total_cents)->toBe(3000)
            ->and($this->product->fresh()->stock_quantity)->toBe(4);
    });

    it('never returns more than was sold', function () {
        app(ReturnSaleItem::class)->handle($this->item, ['quantity' => 2]);

        expect(inventoryErrors(fn () => app(ReturnSaleItem::class)->handle($this->item, ['quantity' => 2]))['quantity'][0])
            ->toBe('Si può rendere al massimo 1 pezzo.')
            ->and(inventoryErrors(fn () => app(ReturnSaleItem::class)->handle($this->item, ['quantity' => 0])))->toHaveKey('quantity')
            ->and($this->item->fresh()->returned_quantity)->toBe(2)
            ->and($this->product->fresh()->stock_quantity)->toBe(4);
    });

    it('accepts returns of an archived product', function () {
        app(DeleteProduct::class)->handle($this->product);

        app(ReturnSaleItem::class)->handle($this->item, ['quantity' => 1]);

        expect(Product::withTrashed()->find($this->product->id)->stock_quantity)->toBe(3);
    });
});
