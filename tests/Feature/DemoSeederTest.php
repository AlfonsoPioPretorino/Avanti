<?php

declare(strict_types=1);

use App\Domain\Analytics\AnalyticsPeriod;
use App\Domain\Analytics\ShopAnalytics;
use App\Domain\Inventory\LowStock;
use App\Enums\AppointmentStatus;
use App\Models\Appointment;
use App\Models\Product;
use App\Models\Sale;
use App\Models\Service;
use App\Models\Shop;
use App\Models\ShopMember;
use App\Models\StockMovement;
use App\Models\User;
use App\Models\WorkingHour;
use Carbon\CarbonImmutable;
use Database\Seeders\DemoSeeder;
use Illuminate\Support\Facades\Notification;

afterEach(fn () => CarbonImmutable::setTestNow());

it('seeds 2 customers without a shop and 2 shops with an owner and a collaborator, booked this week and next', function () {
    CarbonImmutable::setTestNow(CarbonImmutable::parse('2027-03-10 08:00', 'UTC')); // Wednesday
    Notification::fake();

    $this->seed(DemoSeeder::class);

    $users = User::query()->where('email', 'like', '%@'.DemoSeeder::EMAIL_DOMAIN)->get();
    $members = $users->filter(fn (User $user): bool => ShopMember::query()->withoutGlobalScopes()->where('user_id', $user->id)->exists());
    expect($users)->toHaveCount(6)
        ->and($members)->toHaveCount(4)
        ->and($users->diff($members)->pluck('email')->sort()->values()->all())->toBe(['giulia.bianchi@demo.avanti.test', 'luca.verdi@demo.avanti.test']);

    $shops = Shop::query()->withoutGlobalScopes()->get();
    expect($shops)->toHaveCount(2)
        ->and($shops->every(fn (Shop $shop): bool => $shop->is_published))->toBeTrue();
    foreach ($members as $member) {
        expect(ShopMember::query()->withoutGlobalScopes()->where('user_id', $member->id)->count())->toBe(1);
    }

    // Each shop: an owner and a collaborator (staff, own hours, only some services), both booked.
    foreach ($shops as $shop) {
        $staff = ShopMember::query()->withoutGlobalScopes()->where('shop_id', $shop->id)->get();
        expect($staff->pluck('role')->map->value->sort()->values()->all())->toBe(['owner', 'staff']);

        $collaborator = $staff->firstWhere('role.value', 'staff');
        expect(Appointment::query()->withoutGlobalScopes()->where('shop_member_id', $collaborator->id)->count())->toBeGreaterThan(0)
            ->and(WorkingHour::query()->withoutGlobalScopes()->where('shop_member_id', $collaborator->id)->exists())->toBeTrue()
            ->and(Service::query()->withoutGlobalScopes()->where('shop_id', $shop->id)->whereDoesntHave('staff', fn ($q) => $q->whereKey($collaborator->id))->exists())->toBeTrue();
    }

    $appointments = Appointment::query()->withoutGlobalScopes()->get();
    // History: HISTORY_WEEKS (16) weeks before Monday of this week, for the statistics page.
    $historyStart = CarbonImmutable::parse('2026-11-16', 'Europe/Rome')->utc();
    $monday = CarbonImmutable::parse('2027-03-08', 'Europe/Rome')->utc();
    $sundayEnd = CarbonImmutable::parse('2027-03-22', 'Europe/Rome')->utc();
    expect($appointments->every(fn (Appointment $a): bool => $a->starts_at->greaterThanOrEqualTo($historyStart) && $a->starts_at->lessThan($sundayEnd)))->toBeTrue()
        ->and($appointments->filter(fn (Appointment $a): bool => $a->starts_at->lessThan($monday))->every(fn (Appointment $a): bool => ! $a->status->isActive()))->toBeTrue()
        ->and($appointments->filter(fn (Appointment $a): bool => $a->starts_at->isPast())->count())->toBeGreaterThan(0)
        ->and($appointments->filter(fn (Appointment $a): bool => $a->starts_at->isFuture())->count())->toBeGreaterThan(10)
        ->and($appointments->contains(fn (Appointment $a): bool => $a->status === AppointmentStatus::Pending))->toBeTrue();

    foreach ($shops as $shop) {
        expect($appointments->where('shop_id', $shop->id)->count())->toBeGreaterThan(10);

        // The statistics page has something in every section: last 90 days and lapsed customers (60 days).
        $report = (new ShopAnalytics($shop, AnalyticsPeriod::preset('90', 'Europe/Rome')))->compute();
        expect($report['summary']['visits'])->toBeGreaterThan(50)
            ->and($report['summary']['new_customers'])->toBeGreaterThan(0)
            ->and($report['summary']['returning_customers'])->toBeGreaterThan(0)
            ->and($report['summary']['no_shows'])->toBeGreaterThan(0)
            ->and($report['summary']['average_interval_days'])->not->toBeNull()
            ->and(count($report['top_by_value']))->toBeGreaterThan(5)
            ->and($report['services'])->not->toBeEmpty()
            ->and($report['lapsed']['total'])->toBeGreaterThan(0);
    }

    // Demo accounts can still book online: below the shop's max future bookings.
    foreach ($shops as $shop) {
        $limit = $shop->booking_settings->maxFutureBookingsPerCustomer;
        $perCustomer = Appointment::query()->withoutGlobalScopes()->where('shop_id', $shop->id)
            ->whereIn('status', [AppointmentStatus::Pending->value, AppointmentStatus::Confirmed->value])
            ->where('starts_at', '>', now())
            ->whereHas('customer', fn ($q) => $q->withoutGlobalScopes()->whereNotNull('user_id'))
            ->selectRaw('customer_id, count(*) as n')->groupBy('customer_id')->pluck('n');
        expect($perCustomer->max() ?? 0)->toBeLessThan($limit);
    }

    // Inventory: products with a consistent ledger, sales (some linked to appointments), a low-stock product.
    $assertInventory = function () use ($shops): void {
        foreach ($shops as $shop) {
            $products = Product::query()->withoutGlobalScopes()->where('shop_id', $shop->id)->get();
            expect($products)->toHaveCount(count(DemoSeeder::PRODUCTS[$shop->slug]))
                ->and(Sale::query()->withoutGlobalScopes()->where('shop_id', $shop->id)->whereNotNull('appointment_id')->exists())->toBeTrue()
                ->and(LowStock::for($shop)->isEmpty())->toBeFalse();

            foreach ($products as $product) {
                expect((int) StockMovement::query()->withoutGlobalScopes()->where('product_id', $product->id)->sum('quantity'))->toBe($product->stock_quantity);
            }
        }
    };
    $assertInventory();
    $sales = Sale::query()->withoutGlobalScopes()->count();

    // Re-runnable: same users and shops, appointments and inventory history rebuilt.
    $this->seed(DemoSeeder::class);

    expect(User::query()->count())->toBe($users->count())
        ->and(Shop::query()->withoutGlobalScopes()->count())->toBe(2)
        ->and(Sale::query()->withoutGlobalScopes()->count())->toBe($sales);
    $assertInventory();
    Notification::assertNothingSent();
});
