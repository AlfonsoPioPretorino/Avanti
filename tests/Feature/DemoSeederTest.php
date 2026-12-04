<?php

declare(strict_types=1);

use App\Enums\AppointmentStatus;
use App\Models\Appointment;
use App\Models\Shop;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Seeders\DemoSeeder;
use Illuminate\Support\Facades\Notification;

afterEach(fn () => CarbonImmutable::setTestNow());

it('seeds three published demo shops with past and future appointments, idempotently and silently', function () {
    CarbonImmutable::setTestNow(CarbonImmutable::parse('2027-03-10 08:00', 'UTC'));
    Notification::fake();

    $this->seed(DemoSeeder::class);

    $shops = Shop::query()->withoutGlobalScopes()->whereIn('slug', ['barberia-del-naviglio', 'centro-estetico-iris', 'studio-fisioterapia-tevere'])->get();
    expect($shops)->toHaveCount(3)
        ->and($shops->every(fn (Shop $shop): bool => $shop->is_published))->toBeTrue();

    $appointments = Appointment::query()->withoutGlobalScopes();
    expect((clone $appointments)->where('starts_at', '>', now())->count())->toBeGreaterThan(0)
        ->and((clone $appointments)->where('starts_at', '<', now())->count())->toBeGreaterThan(0)
        ->and((clone $appointments)->where('status', AppointmentStatus::Pending->value)->exists())->toBeTrue();

    $users = User::query()->count();
    $this->seed(DemoSeeder::class);

    expect(User::query()->count())->toBe($users)
        ->and(Shop::query()->withoutGlobalScopes()->count())->toBe(3);
    Notification::assertNothingSent();
});
