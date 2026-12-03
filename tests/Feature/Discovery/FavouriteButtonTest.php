<?php

declare(strict_types=1);

use App\Domain\Shop\PublicUrl;
use App\Livewire\Public\FavouriteButton;
use App\Models\Shop;
use App\Models\User;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;

it('renders an accessible, unpressed heart for guests on the shop page', function () {
    $shop = Shop::factory()->published()->create(['name' => 'Barberia']);

    $this->get(route('shops.show', $shop))
        ->assertSee('aria-pressed="false"', false)
        ->assertSee(__('public.favourite.add_label', ['shop' => 'Barberia']));
});

it('sends guests to the login page and back to the shop page afterwards', function () {
    $shop = Shop::factory()->published()->create();

    Livewire::test(FavouriteButton::class, ['shop' => $shop])
        ->call('toggle')
        ->assertRedirect(route('login'));

    expect(session('url.intended'))->toBe(PublicUrl::for($shop));
});

it('toggles the favourite on and off', function () {
    $shop = Shop::factory()->published()->create(['name' => 'Barberia']);
    $user = User::factory()->create();

    $component = Livewire::actingAs($user)->test(FavouriteButton::class, ['shop' => $shop])
        ->assertSet('isFavourite', false)
        ->call('toggle')
        ->assertSet('isFavourite', true)
        ->assertDispatched('toast')
        ->assertSee('aria-pressed="true"', false)
        ->assertSee(__('public.favourite.remove_label', ['shop' => 'Barberia']));

    expect($user->hasFavourite($shop))->toBeTrue();

    $component->call('toggle')->assertSet('isFavourite', false);
    expect($user->hasFavourite($shop))->toBeFalse();
});

it('shows the pressed state when the shop is already a favourite', function () {
    $shop = Shop::factory()->published()->create();
    $user = User::factory()->create();
    $user->favouriteShops()->attach($shop->id, ['created_at' => now()]);

    $this->actingAs($user)->get(route('shops.show', $shop))->assertSee('aria-pressed="true"', false);
});

it('does not add a shop that is no longer public, but lets the user remove it', function () {
    $shop = Shop::factory()->published()->create();
    $user = User::factory()->create();

    $component = Livewire::actingAs($user)->test(FavouriteButton::class, ['shop' => $shop]);
    $shop->forceFill(['is_published' => false])->save();

    $component->call('toggle')
        ->assertSet('isFavourite', false)
        ->assertDispatched('toast', type: 'error');
    expect($user->hasFavourite($shop))->toBeFalse();

    $user->favouriteShops()->attach($shop->id, ['created_at' => now()]);
    Livewire::actingAs($user)->test(FavouriteButton::class, ['shop' => $shop])
        ->assertSet('isFavourite', true)
        ->call('toggle')
        ->assertSet('isFavourite', false);
    expect($user->hasFavourite($shop))->toBeFalse();
});

it('locks the shop id against tampering', function () {
    $shop = Shop::factory()->published()->create();

    Livewire::actingAs(User::factory()->create())
        ->test(FavouriteButton::class, ['shop' => $shop])
        ->set('shopId', 999);
})->throws(CannotUpdateLockedPropertyException::class);
