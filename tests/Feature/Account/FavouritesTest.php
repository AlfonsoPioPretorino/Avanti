<?php

declare(strict_types=1);

use App\Actions\Favourite\ToggleFavourite;
use App\Livewire\Account\Favourites;
use App\Models\Shop;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Livewire\Livewire;

function favourite(User $user, Shop $shop): void
{
    DB::table('favourites')->insert(['user_id' => $user->id, 'shop_id' => $shop->id, 'created_at' => now()]);
}

it('requires login', function (): void {
    $this->get(route('account.favourites'))->assertRedirect(route('login'));
    expect(route('account.favourites', absolute: false))->toBe('/account/preferiti');
});

it('shows an empty state', function (): void {
    $this->actingAs(User::factory()->create())
        ->get(route('account.favourites'))
        ->assertOk()
        ->assertSee(__('account.favourites.empty'))
        ->assertDontSee('account.favourites.');
});

it('lists only the user\'s own favourites, splitting shops that are no longer public', function (): void {
    $user = User::factory()->create();
    $public = Shop::factory()->published()->create(['name' => 'Barberia Uno', 'city' => 'Bari']);
    $offline = Shop::factory()->published()->create(['name' => 'Salone Chiuso']);
    $deleted = Shop::factory()->published()->create(['name' => 'Studio Cancellato']);
    $othersOnly = Shop::factory()->published()->create(['name' => 'Preferito Altrui']);

    favourite($user, $public);
    favourite($user, $offline);
    favourite($user, $deleted);
    favourite(User::factory()->create(), $othersOnly);
    $offline->forceFill(['is_published' => false])->save();
    $deleted->delete();

    Livewire::actingAs($user)->test(Favourites::class)
        ->assertViewHas('available', fn ($shops) => $shops->pluck('id')->all() === [$public->id])
        ->assertViewHas('unavailable', fn ($shops) => $shops->pluck('id')->sort()->values()->all() === collect([$offline->id, $deleted->id])->sort()->values()->all())
        ->assertSee('Barberia Uno')
        ->assertSee('Bari')
        ->assertSee('Salone Chiuso')
        ->assertSee(__('account.favourites.unavailable'))
        ->assertDontSee('Preferito Altrui');
});

it('removes a favourite, including a shop that went offline', function (): void {
    $user = User::factory()->create();
    $public = Shop::factory()->published()->create();
    $offline = Shop::factory()->published()->create();
    favourite($user, $public);
    favourite($user, $offline);
    $offline->forceFill(['is_published' => false])->save();

    Livewire::actingAs($user)->test(Favourites::class)
        ->call('remove', $public->ulid)
        ->assertDispatched('toast')
        ->call('remove', $offline->ulid);

    expect($user->favouriteShops()->count())->toBe(0);
});

it('ignores forged shop ids: never adds a favourite nor touches other users', function (): void {
    $user = User::factory()->create();
    $other = User::factory()->create();
    $notFavourite = Shop::factory()->published()->create();
    $othersFavourite = Shop::factory()->published()->create();
    favourite($other, $othersFavourite);

    Livewire::actingAs($user)->test(Favourites::class)
        ->call('remove', $notFavourite->ulid)
        ->call('remove', $othersFavourite->ulid)
        ->call('remove', (string) $othersFavourite->id)
        ->call('remove', 'non-esiste')
        ->assertNotDispatched('toast');

    expect($user->favouriteShops()->count())->toBe(0)
        ->and($other->hasFavourite($othersFavourite))->toBeTrue();
});

it('links to the public shop page when it exists', function (): void {
    $user = User::factory()->create();
    $shop = Shop::factory()->published()->create();
    app(ToggleFavourite::class)->handle($user, $shop);

    $response = $this->actingAs($user)->get(route('account.favourites'))->assertOk();

    if (Route::has('shops.show')) {
        $response->assertSee(route('shops.show', $shop));
    } else {
        $response->assertSee($shop->name);
    }
});
