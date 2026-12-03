<?php

declare(strict_types=1);

use App\Models\User;
use Illuminate\Support\Facades\Route;

it('adds the customer area links to the account menu only when their routes exist', function () {
    $user = User::factory()->create();
    $names = ['account.appointments.index', 'account.favourites', 'account.privacy'];
    $missing = array_values(array_filter($names, fn (string $name): bool => ! Route::has($name)));

    $response = $this->actingAs($user)->get(route('home'))->assertOk();
    foreach ($missing as $name) {
        $response->assertDontSee('data-account-link="'.$name.'"', false);
    }

    Route::middleware('web')->group(function () use ($missing): void {
        foreach ($missing as $name) {
            Route::get('/_test/'.$name, fn () => 'ok')->name($name);
        }
    });
    Route::getRoutes()->refreshNameLookups();

    $response = $this->actingAs($user)->get(route('home'))->assertOk();
    $response->assertSeeInOrder([
        __('auth.nav.password'),
        __('public.account_menu.appointments'),
        __('public.account_menu.favourites'),
        __('public.account_menu.privacy'),
    ]);
    foreach ($names as $name) {
        $response->assertSee('href="'.route($name).'"', false);
    }
});

it('does not show the account menu to guests', function () {
    $this->get(route('home'))->assertDontSee(__('public.account_menu.favourites'));
});
