<?php

declare(strict_types=1);

use App\Enums\AppointmentStatus;
use App\Livewire\Shop\Calendar\AppointmentPanel;
use App\Livewire\Shop\Calendar\CalendarPage;
use App\Livewire\Shop\Calendar\ManualBooking;
use App\Livewire\Shop\Calendar\PendingRequestsList;
use App\Livewire\Shop\Inventory\NewSale;
use App\Livewire\Shop\Inventory\ShowSale;
use App\Livewire\Shop\Ratings\RatingIndex;
use App\Livewire\Shop\Requests\RequestIndex;
use App\Models\Appointment;
use App\Models\Customer;
use App\Models\Product;
use App\Models\RatingReport;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\Service;
use App\Models\ServiceCategory;
use App\Models\Shop;
use App\Models\ShopMember;
use App\Models\ShopRating;
use App\Models\TimeOff;
use App\Models\User;
use Illuminate\Routing\Route as RoutingRoute;
use Illuminate\Support\Facades\Route;
use Livewire\Livewire;

/*
|--------------------------------------------------------------------------
| Tenant isolation suite (docs/02-ARCHITECTURE.md §3)
|--------------------------------------------------------------------------
|
| Automatically covers EVERY route named `shop.*`: the owner of shop A requests it with shop B's
| slug (and B's records for the other parameters) and must get 403/404.
|
| When you add a shop route with a new parameter (e.g. {appointment}), add a resolver below that
| returns the route key of a record belonging to the given shop. Unknown parameters fail loudly.
| Livewire actions are not routes: add explicit cases for them at the bottom of this file.
|
*/

/**
 * @return array<string, Closure(Shop): string>
 */
function shopRouteParameterResolvers(): array
{
    return [
        'shop' => fn (Shop $shop): string => $shop->slug,
        'member' => fn (Shop $shop): string => (string) ShopMember::factory()->for($shop)->create()->getRouteKey(),
        // Phase 2 parameters (models are created by their features; closures only run when such a route exists).
        'service' => fn (Shop $shop): string => (string) Service::factory()->for($shop)->create()->getRouteKey(),
        'serviceCategory' => fn (Shop $shop): string => (string) ServiceCategory::factory()->for($shop)->create()->getRouteKey(),
        'closure' => fn (Shop $shop): string => (string) App\Models\Closure::factory()->for($shop)->create()->getRouteKey(),
        'timeOff' => fn (Shop $shop): string => (string) TimeOff::factory()->for($shop)->create()->getRouteKey(),
        'format' => fn (Shop $shop): string => 'png',
        // Phase 3.
        'customer' => fn (Shop $shop): string => (string) Customer::factory()->for($shop)->create()->getRouteKey(),
        // Inventory (roadmap "Later" 2).
        'product' => fn (Shop $shop): string => (string) Product::factory()->for($shop)->create()->getRouteKey(),
        'sale' => fn (Shop $shop): string => (string) Sale::factory()->for($shop)->create()->getRouteKey(),
    ];
}

/**
 * @return list<RoutingRoute>
 */
function shopRoutes(): array
{
    return collect(Route::getRoutes()->getRoutes())
        ->filter(fn (RoutingRoute $route): bool => str_starts_with((string) $route->getName(), 'shop.'))
        ->values()
        ->all();
}

/**
 * @return array{0: string, 1: string}
 */
function shopRouteRequest(RoutingRoute $route, Shop $shop): array
{
    $resolvers = shopRouteParameterResolvers();
    $parameters = [];

    foreach ($route->parameterNames() as $name) {
        if (! isset($resolvers[$name])) {
            throw new RuntimeException(
                "Route [{$route->getName()}] has parameter {{$name}} unknown to TenantIsolationTest: "
                .'add a resolver to shopRouteParameterResolvers().'
            );
        }

        $parameters[$name] = $resolvers[$name]($shop);
    }

    $method = collect($route->methods())->first(fn (string $m): bool => $m !== 'HEAD') ?? 'GET';

    return [$method, route($route->getName(), $parameters)];
}

beforeEach(function () {
    $this->shopA = Shop::factory()->active()->create();
    $this->ownerA = ShopMember::factory()->for($this->shopA)->owner()->create()->user;

    $this->shopB = Shop::factory()->active()->create();
    ShopMember::factory()->for($this->shopB)->owner()->create();
});

it('has shop routes to protect', function () {
    expect(shopRoutes())->not->toBeEmpty()
        ->and(collect(shopRoutes())->map->getName())->toContain('shop.dashboard');
});

it('protects every shop route with auth, verified and shop.member', function () {
    foreach (shopRoutes() as $route) {
        $missing = array_diff(['auth', 'verified', 'shop.member'], $route->gatherMiddleware());

        expect($missing)->toBe([], "Route [{$route->getName()}] is missing: ".implode(', ', $missing));
    }
});

it('denies the owner of shop A on every shop route of shop B', function () {
    $leaks = [];

    foreach (shopRoutes() as $route) {
        [$method, $url] = shopRouteRequest($route, $this->shopB);

        $status = $this->actingAs($this->ownerA)->call($method, $url)->getStatusCode();

        if (! in_array($status, [403, 404], true)) {
            $leaks[] = "{$method} {$url} ({$route->getName()}) returned {$status}";
        }
    }

    expect($leaks)->toBe([], "Tenant isolation leaks:\n".implode("\n", $leaks));
});

it('lets the owner reach every GET shop route of their own shop (resolver sanity check)', function () {
    $failures = [];

    foreach (shopRoutes() as $route) {
        [$method, $url] = shopRouteRequest($route, $this->shopA);

        if ($method !== 'GET') {
            continue;
        }

        $status = $this->actingAs($this->ownerA)->get($url)->getStatusCode();

        if (in_array($status, [403, 404], true)) {
            $failures[] = "{$url} ({$route->getName()}) returned {$status}";
        }
    }

    expect($failures)->toBe([], "Owner denied on own shop:\n".implode("\n", $failures));
});

it('denies outsiders on every shop route', function () {
    $outsider = User::factory()->create();

    foreach (shopRoutes() as $route) {
        [$method, $url] = shopRouteRequest($route, $this->shopB);

        expect($this->actingAs($outsider)->call($method, $url)->getStatusCode())
            ->toBeIn([403, 404], "{$method} {$url} leaked to an outsider.");
    }
});

/*
| Livewire actions: add one case per component action that takes record IDs from the client,
| e.g. Livewire::actingAs($this->ownerA)->test(Calendar::class, ['shop' => $this->shopA])
|     ->call('cancel', $appointmentOfShopB->id)->assertForbidden();
*/

it('denies calendar Livewire actions on another shop appointments', function (string $component, string $method, array $extra) {
    $appointmentB = Appointment::factory()
        ->forMember(ShopMember::factory()->for($this->shopB)->create())
        ->create(['internal_note' => 'B']);

    Livewire::actingAs($this->ownerA)
        ->test($component, ['shop' => $this->shopA])
        ->call($method, $appointmentB->ulid, ...$extra)
        ->assertNotFound();

    expect($appointmentB->fresh())->internal_note->toBe('B')->status->toBe(AppointmentStatus::Confirmed);
})->with([
    'open detail panel' => [AppointmentPanel::class, 'open', []],
    'drag & drop' => [CalendarPage::class, 'move', ['2027-01-12T10:00', null, true, true]],
    'banner quick confirm' => [PendingRequestsList::class, 'confirm', []],
    'requests page confirm' => [RequestIndex::class, 'confirm', []],
    'requests page reject' => [RequestIndex::class, 'askReject', []],
]);

it('never confirms another shop request in the bulk confirmation', function () {
    $appointmentB = Appointment::factory()
        ->forMember(ShopMember::factory()->for($this->shopB)->create())
        ->pending()
        ->create();

    Livewire::actingAs($this->ownerA)
        ->test(RequestIndex::class, ['shop' => $this->shopA])
        ->set('selected', [$appointmentB->ulid])
        ->call('confirmSelected')
        ->assertDispatched('toast', type: 'error');

    expect($appointmentB->fresh()->status)->toBe(AppointmentStatus::Pending);
});

it('denies picking another shop customer in the manual booking', function () {
    $customerB = Customer::factory()->for($this->shopB)->create();

    Livewire::actingAs($this->ownerA)
        ->test(ManualBooking::class, ['shop' => $this->shopA])
        ->call('selectCustomer', $customerB->ulid)
        ->assertNotFound();
});

describe('inventory Livewire actions', function () {
    it('denies picking another shop customer in a new sale', function () {
        $customerB = Customer::factory()->for($this->shopB)->create();

        Livewire::actingAs($this->ownerA)
            ->test(NewSale::class, ['shop' => $this->shopA])
            ->call('selectCustomer', $customerB->ulid)
            ->assertNotFound();
    });

    it('never sells another shop product, customer or appointment', function () {
        $productB = Product::factory()->for($this->shopB)->withStock(5)->create();
        $productA = Product::factory()->for($this->shopA)->withStock(5)->create();
        $appointmentB = Appointment::factory()->forMember(ShopMember::factory()->for($this->shopB)->create())->create();

        Livewire::actingAs($this->ownerA)
            ->test(NewSale::class, ['shop' => $this->shopA])
            ->set('lines', [['product' => $productB->ulid, 'quantity' => 1]])
            ->call('save')
            ->assertHasErrors('lines.0.product')
            ->set('lines', [['product' => $productA->ulid, 'quantity' => 1]])
            ->set('appointment', $appointmentB->ulid)
            ->call('save')
            ->assertHasErrors('appointment');

        expect($productB->fresh()->stock_quantity)->toBe(5)
            ->and($productA->fresh()->stock_quantity)->toBe(5)
            ->and(Sale::query()->withoutGlobalScopes()->count())->toBe(0);
    });

    it('denies returning a line of another shop sale', function () {
        $saleA = Sale::factory()->for($this->shopA)->create();
        $itemB = SaleItem::factory()->for(Sale::factory()->for($this->shopB))->create(['quantity' => 2]);

        Livewire::actingAs($this->ownerA)
            ->test(ShowSale::class, ['shop' => $this->shopA, 'sale' => $saleA])
            ->call('startReturn', $itemB->id)
            ->assertNotFound();

        expect($itemB->fresh()->returned_quantity)->toBe(0);
    });
});

describe('ratings Livewire actions', function () {
    it('never replies to or reports another shop rating', function (string $method) {
        $ratingB = ShopRating::factory()->for($this->shopB)->create(['body' => 'B']);

        Livewire::actingAs($this->ownerA)
            ->test(RatingIndex::class, ['shop' => $this->shopA])
            ->call($method, $ratingB->ulid)
            ->assertNotFound();

        expect($ratingB->fresh()->reply_body)->toBeNull()
            ->and(RatingReport::query()->count())->toBe(0);
    })->with(['startReply', 'deleteReply', 'startReport']);
});
