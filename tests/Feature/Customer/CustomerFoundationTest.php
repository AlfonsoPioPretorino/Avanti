<?php

declare(strict_types=1);

use App\Actions\Customer\ResolveCustomerForUser;
use App\Actions\Favourite\ToggleFavourite;
use App\Enums\AppointmentStatus;
use App\Models\Appointment;
use App\Models\Customer;
use App\Models\Shop;
use App\Models\User;
use Illuminate\Support\Facades\Gate;

it('creates the per-shop customer profile on first use and reuses it afterwards', function () {
    $shop = Shop::factory()->published()->create();
    $user = User::factory()->create(['first_name' => 'Giulia', 'last_name' => 'Bianchi', 'phone' => '+393331234567']);

    $first = app(ResolveCustomerForUser::class)->handle($shop, $user);
    $second = app(ResolveCustomerForUser::class)->handle($shop, $user);

    expect($second->id)->toBe($first->id)
        ->and($first->shop_id)->toBe($shop->id)
        ->and($first->user_id)->toBe($user->id)
        ->and([$first->first_name, $first->last_name, $first->email, $first->phone])
        ->toBe(['Giulia', 'Bianchi', $user->email, '+393331234567'])
        ->and(Customer::query()->withoutGlobalScopes()->count())->toBe(1);
});

it('keeps one profile per shop and restores a profile the shop had deleted', function () {
    [$shopA, $shopB] = Shop::factory()->published()->count(2)->create();
    $user = User::factory()->create();
    $deleted = Customer::factory()->for($shopA)->forUser($user)->create();
    $deleted->delete();

    $a = app(ResolveCustomerForUser::class)->handle($shopA, $user);
    $b = app(ResolveCustomerForUser::class)->handle($shopB, $user);

    expect($a->id)->toBe($deleted->id)
        ->and($a->trashed())->toBeFalse()
        ->and($b->shop_id)->toBe($shopB->id)
        ->and($user->customerProfiles()->count())->toBe(2);
});

it('toggles a favourite only for publicly visible shops', function () {
    $user = User::factory()->create();
    $public = Shop::factory()->published()->create();
    $draft = Shop::factory()->create();
    $toggle = app(ToggleFavourite::class);

    expect($toggle->handle($user, $public))->toBeTrue()
        ->and($user->hasFavourite($public))->toBeTrue()
        ->and($toggle->handle($user, $draft))->toBeFalse()
        ->and($user->favouriteShops()->pluck('shops.id')->all())->toBe([$public->id])
        ->and($toggle->handle($user, $public))->toBeFalse()
        ->and($user->hasFavourite($public))->toBeFalse();
});

it('lets a favourite be removed after the shop went offline', function () {
    $user = User::factory()->create();
    $shop = Shop::factory()->published()->create();
    app(ToggleFavourite::class)->handle($user, $shop);
    $shop->forceFill(['is_published' => false])->save();

    expect(app(ToggleFavourite::class)->handle($user, $shop))->toBeFalse()
        ->and($user->hasFavourite($shop))->toBeFalse();
});

it('lets only the linked customer see and manage their appointment as a customer', function () {
    $user = User::factory()->create();
    $shop = Shop::factory()->published()->create();
    $customer = Customer::factory()->for($shop)->forUser($user)->create();
    $appointment = Appointment::factory()->for($shop)->forCustomer($customer)->create();
    $guestAppointment = Appointment::factory()->for($shop)->create();
    $stranger = User::factory()->create();

    expect(Gate::forUser($user)->allows('viewAsCustomer', $appointment))->toBeTrue()
        ->and(Gate::forUser($user)->allows('manageAsCustomer', $appointment))->toBeTrue()
        ->and(Gate::forUser($stranger)->allows('viewAsCustomer', $appointment))->toBeFalse()
        ->and(Gate::forUser($user)->allows('viewAsCustomer', $guestAppointment))->toBeFalse();

    $appointment->forceFill(['status' => AppointmentStatus::Completed])->save();

    expect(Gate::forUser($user)->allows('viewAsCustomer', $appointment))->toBeTrue()
        ->and(Gate::forUser($user)->allows('manageAsCustomer', $appointment))->toBeFalse();
});
