<?php

declare(strict_types=1);

use App\Enums\AppointmentStatus;
use App\Models\Appointment;
use App\Models\Shop;
use App\Models\ShopMember;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Seeders\DemoSeeder;
use Illuminate\Support\Facades\Notification;

afterEach(fn () => CarbonImmutable::setTestNow());

it('seeds 2 customers without a shop and 2 owners with one published shop each, booked this week and next', function () {
    CarbonImmutable::setTestNow(CarbonImmutable::parse('2027-03-10 08:00', 'UTC')); // Wednesday
    Notification::fake();

    $this->seed(DemoSeeder::class);

    $users = User::query()->where('email', 'like', '%@'.DemoSeeder::EMAIL_DOMAIN)->get();
    $owners = $users->filter(fn (User $user): bool => ShopMember::query()->withoutGlobalScopes()->where('user_id', $user->id)->exists());
    expect($users)->toHaveCount(4)
        ->and($owners)->toHaveCount(2)
        ->and($users->diff($owners)->pluck('email')->sort()->values()->all())->toBe(['giulia.bianchi@demo.avanti.test', 'luca.verdi@demo.avanti.test']);

    $shops = Shop::query()->withoutGlobalScopes()->get();
    expect($shops)->toHaveCount(2)
        ->and($shops->every(fn (Shop $shop): bool => $shop->is_published))->toBeTrue();
    foreach ($owners as $owner) {
        expect(ShopMember::query()->withoutGlobalScopes()->where('user_id', $owner->id)->count())->toBe(1);
    }

    $appointments = Appointment::query()->withoutGlobalScopes()->get();
    $monday = CarbonImmutable::parse('2027-03-08', 'Europe/Rome')->utc();
    $sundayEnd = CarbonImmutable::parse('2027-03-22', 'Europe/Rome')->utc();
    expect($appointments->every(fn (Appointment $a): bool => $a->starts_at->greaterThanOrEqualTo($monday) && $a->starts_at->lessThan($sundayEnd)))->toBeTrue()
        ->and($appointments->filter(fn (Appointment $a): bool => $a->starts_at->isPast())->count())->toBeGreaterThan(0)
        ->and($appointments->filter(fn (Appointment $a): bool => $a->starts_at->isFuture())->count())->toBeGreaterThan(10)
        ->and($appointments->contains(fn (Appointment $a): bool => $a->status === AppointmentStatus::Pending))->toBeTrue();

    foreach ($shops as $shop) {
        expect($appointments->where('shop_id', $shop->id)->count())->toBeGreaterThan(10);
    }

    // Re-runnable: same users and shops, appointments rebuilt.
    $this->seed(DemoSeeder::class);

    expect(User::query()->count())->toBe($users->count())
        ->and(Shop::query()->withoutGlobalScopes()->count())->toBe(2);
    Notification::assertNothingSent();
});
