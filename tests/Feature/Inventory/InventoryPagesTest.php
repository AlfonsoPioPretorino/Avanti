<?php

declare(strict_types=1);

use App\Actions\Inventory\RecordSale;
use App\Livewire\Shop\Inventory\EditProduct;
use App\Livewire\Shop\Inventory\NewSale;
use App\Livewire\Shop\Inventory\ProductIndex;
use App\Livewire\Shop\Inventory\SaleIndex;
use App\Livewire\Shop\Inventory\ShowProduct;
use App\Livewire\Shop\Inventory\ShowSale;
use App\Models\Appointment;
use App\Models\Customer;
use App\Models\Product;
use App\Models\Sale;
use App\Models\Shop;
use App\Models\ShopMember;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;
use Tests\Support\A11yAudit;

beforeEach(function () {
    $this->shop = Shop::factory()->active()->create();
    $this->ownerMember = ShopMember::factory()->for($this->shop)->owner()->create();
    $this->owner = $this->ownerMember->user;
    $this->staffMember = ShopMember::factory()->for($this->shop)->staff()->create();
    $this->staff = $this->staffMember->user;
});

describe('product list', function () {
    it('shows products with price and stock, and the cost to owners only', function () {
        Product::factory()->for($this->shop)->withStock(7)->create(['name' => 'Shampoo nutriente', 'price_cents' => 123456, 'cost_cents' => 65432]);

        $this->actingAs($this->owner)->get(route('shop.inventory.index', ['shop' => $this->shop]))
            ->assertOk()
            ->assertSee('Shampoo nutriente')->assertSee('€ 1.234,56')->assertSee('€ 654,32')
            ->assertSee(__('inventory.index.add'));

        $this->actingAs($this->staff)->get(route('shop.inventory.index', ['shop' => $this->shop]))
            ->assertOk()
            ->assertSee('Shampoo nutriente')->assertSee('€ 1.234,56')
            ->assertDontSee('€ 654,32')->assertDontSee(__('inventory.index.columns.cost'))
            ->assertDontSee(__('inventory.index.add'))
            ->assertDontSee(route('shop.inventory.show', ['shop' => $this->shop, 'product' => Product::query()->first()]));
    });

    it('searches and filters the low-stock products', function () {
        Product::factory()->for($this->shop)->withStock(1)->lowStockAt(2)->create(['name' => 'Cera opaca', 'sku' => 'CE-1']);
        Product::factory()->for($this->shop)->withStock(9)->lowStockAt(2)->create(['name' => 'Lacca forte']);

        Livewire::actingAs($this->owner)->test(ProductIndex::class, ['shop' => $this->shop])
            ->assertSee('Cera opaca')->assertSee('Lacca forte')
            ->set('search', 'ce-1')->assertSee('Cera opaca')->assertDontSee('Lacca forte')
            ->set('search', '')->set('stock', ProductIndex::FILTER_LOW)
            ->assertSee('Cera opaca')->assertDontSee('Lacca forte');
    });

    it('shows the low-stock alert on the list and the dashboard', function () {
        Product::factory()->for($this->shop)->withStock(1)->lowStockAt(3)->create(['name' => 'Cera opaca']);
        Product::factory()->for($this->shop)->withStock(0)->create(['name' => 'Senza soglia']);

        foreach (['shop.inventory.index', 'shop.dashboard'] as $route) {
            $this->actingAs($this->staff)->get(route($route, ['shop' => $this->shop]))
                ->assertOk()
                ->assertSee('data-test="low-stock-alert"', false)
                ->assertSee('Un prodotto sta per finire')
                ->assertSee('Cera opaca')->assertSee('ne resta 1 (soglia 3)');
        }
    });

    it('shows no alert when nothing is low', function () {
        Product::factory()->for($this->shop)->withStock(5)->lowStockAt(3)->create();

        $this->actingAs($this->owner)->get(route('shop.dashboard', ['shop' => $this->shop]))
            ->assertOk()->assertDontSee('data-test="low-stock-alert"', false);
    });
});

describe('product form and page', function () {
    it('creates a product and lands on its page', function () {
        Livewire::actingAs($this->owner)->test(EditProduct::class, ['shop' => $this->shop])
            ->set('name', 'Shampoo nutriente')
            ->set('price', '12,50')
            ->set('cost', '6')
            ->set('initial_stock', '8')
            ->set('low_stock_threshold', '2')
            ->call('save')
            ->assertHasNoErrors()
            ->assertRedirect(route('shop.inventory.show', ['shop' => $this->shop, 'product' => Product::query()->sole()]));

        expect(Product::query()->sole())->price_cents->toBe(1250)->stock_quantity->toBe(8);
    });

    it('edits and archives a product', function () {
        $product = Product::factory()->for($this->shop)->create(['name' => 'Vecchio', 'price_cents' => 1000]);

        Livewire::actingAs($this->owner)->test(EditProduct::class, ['shop' => $this->shop, 'product' => $product])
            ->assertSet('price', '10,00')
            ->set('name', 'Nuovo')
            ->call('save')
            ->assertHasNoErrors();

        expect($product->fresh()->name)->toBe('Nuovo');

        Livewire::actingAs($this->owner)->test(EditProduct::class, ['shop' => $this->shop, 'product' => $product])
            ->call('delete')
            ->assertRedirect(route('shop.inventory.index', ['shop' => $this->shop]));

        expect($product->fresh()->trashed())->toBeTrue();
        $this->actingAs($this->owner)->get(route('shop.inventory.show', ['shop' => $this->shop, 'product' => $product->ulid]))->assertNotFound();
    });

    it('loads and adjusts stock from the product page, keeping each form errors apart', function () {
        $product = Product::factory()->for($this->shop)->withStock(3)->create(['cost_cents' => 400]);

        Livewire::actingAs($this->owner)->test(ShowProduct::class, ['shop' => $this->shop, 'product' => $product])
            ->assertSee('€ 4,00')
            ->set('load_quantity', '5')->set('load_note', 'DDT 7')
            ->call('loadStock')
            ->assertHasNoErrors()
            ->assertDispatched('toast')
            ->call('adjustStock')
            ->assertHasErrors(['adjust.counted', 'adjust.note'])
            ->assertHasNoErrors(['load.note'])
            ->set('counted', '6')->set('adjust_note', 'Inventario')
            ->call('adjustStock')
            ->assertHasNoErrors()
            ->assertSee('Inventario')->assertSee('DDT 7');

        expect($product->fresh()->stock_quantity)->toBe(6);
    });

    it('keeps the product id locked', function () {
        $product = Product::factory()->for($this->shop)->create();

        Livewire::actingAs($this->owner)->test(ShowProduct::class, ['shop' => $this->shop, 'product' => $product])
            ->set('productUlid', 'x');
    })->throws(CannotUpdateLockedPropertyException::class);

    it('keeps product pages, forms and stock changes away from staff', function () {
        $product = Product::factory()->for($this->shop)->withStock(3)->create();

        foreach (['shop.inventory.create' => [], 'shop.inventory.show' => ['product' => $product], 'shop.inventory.edit' => ['product' => $product]] as $route => $params) {
            $this->actingAs($this->staff)->get(route($route, ['shop' => $this->shop] + $params))->assertForbidden();
        }

        expect($this->staff->can('manageStock', $product))->toBeFalse()
            ->and($this->staff->can('viewCost', [Product::class, $this->shop]))->toBeFalse()
            ->and($this->owner->can('viewCost', [Product::class, $this->shop]))->toBeTrue();
    });
});

describe('sales', function () {
    beforeEach(function () {
        $this->shampoo = Product::factory()->for($this->shop)->withStock(5)->create(['name' => 'Shampoo', 'price_cents' => 1250, 'barcode' => '8001234567890', 'sku' => 'SH-1']);
        $this->customer = Customer::factory()->for($this->shop)->create(['first_name' => 'Giulia', 'last_name' => 'Bianchi']);
    });

    it('lets staff record a sale and see it', function () {
        Livewire::actingAs($this->staff)->test(NewSale::class, ['shop' => $this->shop])
            ->set('code', '8001234567890')->call('addByCode')
            ->set('code', 'sh-1')->call('addByCode')
            ->assertSet('lines', [['product' => $this->shampoo->ulid, 'quantity' => 2]])
            ->assertSee('Totale € 25,00')
            ->set('customerSearch', 'Giul')
            ->assertSee('Giulia Bianchi')
            ->call('selectCustomer', $this->customer->ulid)
            ->set('payment_method', 'cash')
            ->call('save')
            ->assertHasNoErrors();

        $sale = Sale::query()->sole();

        expect($sale)->shop_member_id->toBe($this->staffMember->id)->customer_id->toBe($this->customer->id)->total_cents->toBe(2500)
            ->and($this->shampoo->fresh()->stock_quantity)->toBe(3);

        $this->actingAs($this->staff)->get(route('shop.sales.show', ['shop' => $this->shop, 'sale' => $sale]))
            ->assertOk()->assertSee('Shampoo')->assertSee('Giulia Bianchi')->assertDontSee(__('inventory.sale.return_submit'));
    });

    it('reports an unknown code and a short stock on the form', function () {
        Livewire::actingAs($this->staff)->test(NewSale::class, ['shop' => $this->shop])
            ->set('code', 'NOPE')->call('addByCode')
            ->assertHasErrors('code')
            ->set('lines', [['product' => $this->shampoo->ulid, 'quantity' => 6]])
            ->call('save')
            ->assertHasErrors('lines.0.quantity');

        expect(Sale::query()->count())->toBe(0);
    });

    it('prefills customer and appointment from the query string, only within the shop', function () {
        $appointment = Appointment::factory()->forMember($this->ownerMember)->create(['customer_id' => $this->customer->id, 'starts_at' => now()->subHour()]);
        $foreign = Customer::factory()->for(Shop::factory()->create())->create();

        Livewire::withQueryParams(['appuntamento' => $appointment->ulid])
            ->actingAs($this->owner)->test(NewSale::class, ['shop' => $this->shop])
            ->assertSet('customerUlid', $this->customer->ulid)
            ->assertSet('appointment', $appointment->ulid);

        Livewire::withQueryParams(['cliente' => $foreign->ulid])
            ->actingAs($this->owner)->test(NewSale::class, ['shop' => $this->shop])
            ->assertSet('customerUlid', null);

        // A staff member who cannot see the owner's appointment gets no prefill.
        Livewire::withQueryParams(['appuntamento' => $appointment->ulid])
            ->actingAs($this->staff)->test(NewSale::class, ['shop' => $this->shop])
            ->assertSet('appointment', '');
    });

    it('shows staff only their own sales and lets owners see and return everything', function () {
        $own = Sale::factory()->for($this->shop)->create(['shop_member_id' => $this->staffMember->id, 'total_cents' => 1111]);
        $others = Sale::factory()->for($this->shop)->create(['shop_member_id' => $this->ownerMember->id, 'total_cents' => 2222]);

        Livewire::actingAs($this->staff)->test(SaleIndex::class, ['shop' => $this->shop])
            ->assertSee('€ 11,11')->assertDontSee('€ 22,22');
        Livewire::actingAs($this->owner)->test(SaleIndex::class, ['shop' => $this->shop])
            ->assertSee('€ 11,11')->assertSee('€ 22,22');

        $this->actingAs($this->staff)->get(route('shop.sales.show', ['shop' => $this->shop, 'sale' => $others]))->assertForbidden();
        $this->actingAs($this->staff)->get(route('shop.sales.show', ['shop' => $this->shop, 'sale' => $own]))->assertOk();

        expect($this->staff->can('returnItems', $own))->toBeFalse()
            ->and($this->owner->can('returnItems', $own))->toBeTrue();
    });

    it('lets the owner return a line from the sale page', function () {
        $sale = app(RecordSale::class)->handle($this->staffMember, ['lines' => [['product' => $this->shampoo->ulid, 'quantity' => 2]]]);
        $item = $sale->items()->sole();

        Livewire::actingAs($this->owner)->test(ShowSale::class, ['shop' => $this->shop, 'sale' => $sale])
            ->call('startReturn', $item->id)
            ->set('return_quantity', 3)
            ->call('confirmReturn')
            ->assertHasErrors('quantity')
            ->set('return_quantity', 1)
            ->call('confirmReturn')
            ->assertHasNoErrors()
            ->assertSee('1 reso')
            ->assertSee('Di cui resi: € 12,50');

        expect($this->shampoo->fresh()->stock_quantity)->toBe(4);

        Livewire::actingAs($this->staff)->test(ShowSale::class, ['shop' => $this->shop, 'sale' => $sale])
            ->call('startReturn', $item->id)
            ->assertForbidden();
    });
});

it('passes the static accessibility audit on every inventory page', function () {
    $product = Product::factory()->for($this->shop)->withStock(3)->lowStockAt(5)->create(['barcode' => '8001234567890']);
    $customer = Customer::factory()->for($this->shop)->create();
    $sale = app(RecordSale::class)->handle($this->ownerMember, [
        'lines' => [['product' => $product->ulid, 'quantity' => 1]], 'customer' => $customer->ulid,
    ]);

    foreach ([
        route('shop.inventory.index', ['shop' => $this->shop]),
        route('shop.inventory.create', ['shop' => $this->shop]),
        route('shop.inventory.show', ['shop' => $this->shop, 'product' => $product]),
        route('shop.inventory.edit', ['shop' => $this->shop, 'product' => $product]),
        route('shop.sales.index', ['shop' => $this->shop]),
        route('shop.sales.create', ['shop' => $this->shop, 'cliente' => $customer->ulid]),
        route('shop.sales.show', ['shop' => $this->shop, 'sale' => $sale]),
    ] as $url) {
        expect(A11yAudit::page($this->actingAs($this->owner)->get($url)->assertOk()->getContent()))->toBe([], $url);
    }
});
