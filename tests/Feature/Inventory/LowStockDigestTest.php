<?php

declare(strict_types=1);

use App\Actions\Scheduler\SendLowStockDigests;
use App\Domain\Inventory\LowStock;
use App\Models\Product;
use App\Models\Shop;
use App\Models\ShopMember;
use App\Notifications\LowStockDigest;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Notification;

beforeEach(function () {
    Notification::fake();

    $this->shop = Shop::factory()->active()->create(['name' => 'Barberia Ferrante']);
    $this->owner = ShopMember::factory()->for($this->shop)->owner()->create();
    $this->staff = ShopMember::factory()->for($this->shop)->staff()->create();
});

it('finds active products at or below their own threshold, most urgent first', function () {
    $atThreshold = Product::factory()->for($this->shop)->withStock(2)->lowStockAt(2)->create(['name' => 'B']);
    $empty = Product::factory()->for($this->shop)->lowStockAt(1)->create(['name' => 'A']);
    Product::factory()->for($this->shop)->withStock(3)->lowStockAt(2)->create();           // above
    Product::factory()->for($this->shop)->create();                                         // no threshold
    Product::factory()->for($this->shop)->inactive()->lowStockAt(5)->create();              // not on sale
    $archived = Product::factory()->for($this->shop)->lowStockAt(5)->create();
    $archived->delete();
    Product::factory()->for(Shop::factory()->active()->create())->lowStockAt(5)->create();  // other shop

    $lowStock = LowStock::for($this->shop);

    expect($lowStock->count)->toBe(2)
        ->and($lowStock->products->pluck('id')->all())->toBe([$empty->id, $atThreshold->id]);
});

it('e-mails the owners only of active shops with something low', function () {
    Product::factory()->for($this->shop)->withStock(1)->lowStockAt(2)->create(['name' => 'Cera opaca']);

    $calm = Shop::factory()->active()->create();
    $calmOwner = ShopMember::factory()->for($calm)->owner()->create();
    Product::factory()->for($calm)->withStock(9)->lowStockAt(2)->create();

    $suspended = Shop::factory()->suspended()->create();
    $suspendedOwner = ShopMember::factory()->for($suspended)->owner()->create();
    Product::factory()->for($suspended)->lowStockAt(2)->create();

    $withoutFeature = Shop::factory()->active()->create(['plan_code' => 'no-inventory-test-plan']);
    $withoutFeatureOwner = ShopMember::factory()->for($withoutFeature)->owner()->create();
    Product::factory()->for($withoutFeature)->lowStockAt(2)->create();

    expect(app(SendLowStockDigests::class)->handle())->toBe(1);

    Notification::assertSentTo($this->owner->user, LowStockDigest::class, fn (LowStockDigest $n) => $n->count === 1 && $n->products[0]['name'] === 'Cera opaca');
    Notification::assertNotSentTo([$this->staff->user, $calmOwner->user, $suspendedOwner->user, $withoutFeatureOwner->user], LowStockDigest::class);
});

it('renders the digest in Italian with a link to the low-stock list', function () {
    Product::factory()->for($this->shop)->withStock(1)->lowStockAt(3)->create(['name' => 'Cera opaca']);
    Product::factory()->for($this->shop)->lowStockAt(3)->create(['name' => 'Cera opaca']);
    $lowStock = LowStock::for($this->shop);

    $mail = (new LowStockDigest($this->shop, 3, $lowStock->products))->toMail($this->owner->user);

    expect($mail->subject)->toBe('Barberia Ferrante: 3 prodotti stanno per finire')
        ->and($mail->viewData['details'])->toBe(['Cera opaca' => 'esaurito (soglia 3)', 'Cera opaca (2)' => 'ne resta 1 (soglia 3)'])
        ->and($mail->actionUrl)->toBe(route('shop.inventory.index', ['shop' => $this->shop, 'scorte' => 'basse']))
        ->and($mail->introLines)->toContain('E un altro prodotto.');
});

it('is scheduled every morning at 08:00 Rome time', function () {
    $event = collect(app(Schedule::class)->events())
        ->first(fn (Event $event) => str_contains((string) $event->command, 'avanti:low-stock-digest'));

    expect($event)->not->toBeNull()
        ->and($event->expression)->toBe('0 8 * * *')
        ->and($event->timezone)->toBe('Europe/Rome');
});

it('runs from the command', function () {
    Product::factory()->for($this->shop)->lowStockAt(1)->create();

    $this->artisan('avanti:low-stock-digest')->assertSuccessful();

    Notification::assertSentTo($this->owner->user, LowStockDigest::class);
});
