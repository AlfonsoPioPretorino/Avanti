<?php

declare(strict_types=1);

use App\Domain\Features\Features;
use App\Domain\Inventory\LowStock;
use App\Livewire\Shop\Calendar\AppointmentPanel;
use App\Livewire\Shop\Inventory\NewSale;
use App\Livewire\Shop\Inventory\ProductIndex;
use App\Models\Appointment;
use App\Models\Product;
use App\Models\Sale;
use App\Models\Shop;
use App\Models\ShopMember;
use Illuminate\Routing\Route as RoutingRoute;
use Illuminate\Support\Facades\Route;
use Livewire\Livewire;

/*
 * Inventory is a paid feature that is ON by default until plans exist (Features matrix, `free` plan).
 * A shop whose plan lacks it (here: an unknown plan, which enables nothing) must not see or reach it.
 */

const PLAN_WITHOUT_INVENTORY = 'no-inventory-test-plan';

beforeEach(function () {
    $this->shop = Shop::factory()->active()->create();
    $this->ownerMember = ShopMember::factory()->for($this->shop)->owner()->create();
    $this->owner = $this->ownerMember->user;
    $this->product = Product::factory()->for($this->shop)->withStock(1)->lowStockAt(2)->create(['name' => 'Cera opaca']);
    $this->sale = Sale::factory()->for($this->shop)->create();
});

/**
 * @return list<RoutingRoute>
 */
function inventoryRoutes(): array
{
    return collect(Route::getRoutes()->getRoutes())
        ->filter(fn (RoutingRoute $route): bool => str_starts_with((string) $route->getName(), 'shop.inventory.') || str_starts_with((string) $route->getName(), 'shop.sales.'))
        ->values()
        ->all();
}

function inventoryRouteUrl(RoutingRoute $route, Shop $shop, Product $product, Sale $sale): string
{
    $parameters = ['shop' => $shop->slug];
    if (in_array('product', $route->parameterNames(), true)) {
        $parameters['product'] = $product->ulid;
    }
    if (in_array('sale', $route->parameterNames(), true)) {
        $parameters['sale'] = $sale->ulid;
    }

    return route($route->getName(), $parameters);
}

it('is on by default for the free plan', function () {
    expect($this->shop->plan_code)->toBe('free')
        ->and(Features::for($this->shop)->enabled(Features::INVENTORY))->toBeTrue();
});

it('puts every inventory route behind the feature middleware', function () {
    expect(inventoryRoutes())->toHaveCount(7);

    foreach (inventoryRoutes() as $route) {
        expect($route->gatherMiddleware())->toContain('shop.feature:'.Features::INVENTORY);
    }
});

it('shows the navigation entry and opens every page when enabled', function () {
    $this->actingAs($this->owner)->get(route('shop.dashboard', ['shop' => $this->shop]))
        ->assertOk()
        ->assertSee(route('shop.inventory.index', ['shop' => $this->shop]))
        ->assertSee(__('inventory.nav'));

    foreach (inventoryRoutes() as $route) {
        $this->actingAs($this->owner)->get(inventoryRouteUrl($route, $this->shop, $this->product, $this->sale))->assertOk();
    }
});

it('offers a product sale from the appointment panel only with the feature', function () {
    $appointment = Appointment::factory()->forMember($this->ownerMember)->create();
    $panel = fn () => Livewire::actingAs($this->owner)->test(AppointmentPanel::class, ['shop' => $this->shop])->call('open', $appointment->ulid);

    $panel()->assertSee('data-test="panel-sell-products"', false)
        ->assertSee(route('shop.sales.create', ['shop' => $this->shop, 'appuntamento' => $appointment->ulid]), false);

    $this->shop->forceFill(['plan_code' => PLAN_WITHOUT_INVENTORY])->save();

    $panel()->assertDontSee('data-test="panel-sell-products"', false);
});

describe('when the plan lacks inventory', function () {
    beforeEach(function () {
        $this->shop->forceFill(['plan_code' => PLAN_WITHOUT_INVENTORY])->save();
    });

    it('returns 404 on every inventory page', function () {
        foreach (inventoryRoutes() as $route) {
            $this->actingAs($this->owner)->get(inventoryRouteUrl($route, $this->shop, $this->product, $this->sale))->assertNotFound();
        }
    });

    it('hides the navigation entry and the low-stock alert', function () {
        $this->actingAs($this->owner)->get(route('shop.dashboard', ['shop' => $this->shop]))
            ->assertOk()
            ->assertDontSee(route('shop.inventory.index', ['shop' => $this->shop]))
            ->assertDontSee('data-test="low-stock-alert"', false);

        expect(LowStock::for($this->shop)->isEmpty())->toBeTrue();
    });

    it('denies every inventory ability', function () {
        expect($this->owner->can('viewAny', [Product::class, $this->shop]))->toBeFalse()
            ->and($this->owner->can('create', [Product::class, $this->shop]))->toBeFalse()
            ->and($this->owner->can('view', $this->product))->toBeFalse()
            ->and($this->owner->can('manageStock', $this->product))->toBeFalse()
            ->and($this->owner->can('viewCost', [Product::class, $this->shop]))->toBeFalse()
            ->and($this->owner->can('create', [Sale::class, $this->shop]))->toBeFalse()
            ->and($this->owner->can('viewAny', [Sale::class, $this->shop]))->toBeFalse()
            ->and($this->owner->can('view', $this->sale))->toBeFalse()
            ->and($this->owner->can('returnItems', $this->sale))->toBeFalse();
    });

    it('blocks the Livewire components even when mounted directly', function () {
        Livewire::actingAs($this->owner)->test(ProductIndex::class, ['shop' => $this->shop])->assertForbidden();
        Livewire::actingAs($this->owner)->test(NewSale::class, ['shop' => $this->shop])->assertForbidden();
    });

    it('blocks a Livewire action sent after the plan changed', function () {
        $this->shop->forceFill(['plan_code' => 'free'])->save();
        $component = Livewire::actingAs($this->owner)->test(NewSale::class, ['shop' => $this->shop])
            ->set('lines', [['product' => $this->product->ulid, 'quantity' => 1]]);

        $this->shop->forceFill(['plan_code' => PLAN_WITHOUT_INVENTORY])->save();

        $component->call('save')->assertForbidden();

        expect($this->product->fresh()->stock_quantity)->toBe(1);
    });
});
