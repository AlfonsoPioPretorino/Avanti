<?php

declare(strict_types=1);

use App\Livewire\Shop\Settings\Branding;
use App\Models\Shop;
use App\Models\ShopMember;
use App\Models\ShopPhoto;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

/*
| Livewire actions that take record ids from the client (docs/02-ARCHITECTURE.md §3): the owner of
| shop A must not be able to touch shop B's gallery photos through their own Branding component.
*/

beforeEach(function () {
    Storage::fake('public');

    $this->shopA = Shop::factory()->active()->create();
    $this->ownerA = ShopMember::factory()->for($this->shopA)->owner()->create()->user;

    $this->shopB = Shop::factory()->active()->create();
    ShopMember::factory()->for($this->shopB)->owner()->create();
    $this->photoB = ShopPhoto::factory()->for($this->shopB)->create(['caption' => 'Originale', 'sort_order' => 0]);
    ShopPhoto::factory()->for($this->shopB)->create(['sort_order' => 1]);
});

it('does not let an owner act on another shop photo', function (string $method, array $extra) {
    Livewire::actingAs($this->ownerA)
        ->test(Branding::class, ['shop' => $this->shopA])
        ->set("captions.{$this->photoB->id}", 'Hacked')
        ->call($method, $this->photoB->id, ...$extra)
        ->assertNotFound();

    expect($this->photoB->fresh())
        ->not->toBeNull()
        ->caption->toBe('Originale')
        ->sort_order->toBe(0);
})->with([
    'caption' => ['saveCaption', []],
    'move' => ['movePhoto', ['down']],
    'delete' => ['deletePhoto', []],
]);

it('does not show another shop photos in the gallery', function () {
    Livewire::actingAs($this->ownerA)
        ->test(Branding::class, ['shop' => $this->shopA])
        ->assertSet('captions', [])
        ->assertDontSee($this->photoB->url());
});
