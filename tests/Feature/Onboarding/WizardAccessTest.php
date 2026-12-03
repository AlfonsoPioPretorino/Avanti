<?php

declare(strict_types=1);

use App\Livewire\Shop\Onboarding\Wizard;
use App\Models\Service;
use App\Models\Shop;
use App\Models\ShopMember;
use App\Models\User;
use Livewire\Livewire;

beforeEach(function () {
    $this->shop = Shop::factory()->create();
    $this->owner = ShopMember::factory()->for($this->shop)->owner()->create()->user;
    $this->staff = ShopMember::factory()->for($this->shop)->staff()->create()->user;
});

it('is available to owners only', function () {
    $this->actingAs($this->owner)->get(route('shop.onboarding', ['shop' => $this->shop]))
        ->assertOk()
        ->assertSeeLivewire(Wizard::class)
        ->assertSee(__('onboarding.wizard.step_of', ['current' => 1, 'total' => 8]));

    $this->actingAs($this->staff)->get(route('shop.onboarding', ['shop' => $this->shop]))->assertForbidden();
    $this->actingAs(User::factory()->create())->get(route('shop.onboarding', ['shop' => $this->shop]))->assertNotFound();
});

it('opens the step given in ?passo= and clamps invalid values', function () {
    $this->actingAs($this->owner)->get(route('shop.onboarding', ['shop' => $this->shop, 'passo' => 3]))
        ->assertOk()->assertSee(__('onboarding.wizard.step_of', ['current' => 3, 'total' => 8]));

    Livewire::withQueryParams(['passo' => 99])->actingAs($this->owner)
        ->test(Wizard::class, ['shop' => $this->shop])
        ->assertSet('step', 8);

    Livewire::withQueryParams(['passo' => -2])->actingAs($this->owner)
        ->test(Wizard::class, ['shop' => $this->shop])
        ->assertSet('step', 1);
});

it('re-authorises every action: a demoted owner cannot keep using an open wizard', function () {
    $component = Livewire::actingAs($this->owner)->test(Wizard::class, ['shop' => $this->shop]);

    $this->shop->members()->where('user_id', $this->owner->id)->update(['role' => 'staff']);

    $component->set('name', 'Preso!')->call('next')->assertForbidden();

    expect($this->shop->fresh()->name)->not->toBe('Preso!');
});

it('does not let an owner remove another shop service through the wizard', function () {
    $other = Shop::factory()->create();
    ShopMember::factory()->for($other)->owner()->create();
    $foreign = Service::factory()->for($other)->create();

    Livewire::actingAs($this->owner)
        ->test(Wizard::class, ['shop' => $this->shop])
        ->call('removeService', $foreign->id)
        ->assertNotFound();

    expect($foreign->fresh()->trashed())->toBeFalse();
});

it('does not allow skipping required steps', function () {
    Livewire::withQueryParams(['passo' => 3])->actingAs($this->owner)
        ->test(Wizard::class, ['shop' => $this->shop])
        ->call('skip')
        ->assertStatus(422);
});

it('cannot change the locked shop', function () {
    $other = Shop::factory()->create();

    expect(fn () => Livewire::actingAs($this->owner)
        ->test(Wizard::class, ['shop' => $this->shop])
        ->set('shop', $other))->toThrow(Exception::class);
});

it('renders every step', function (int $step, string $key) {
    Service::factory()->for($this->shop)->create(['name' => 'Piega']);

    $this->actingAs($this->owner)->get(route('shop.onboarding', ['shop' => $this->shop, 'passo' => $step]))
        ->assertOk()
        ->assertSee(__('onboarding.steps.'.$key))
        ->assertSee(__('onboarding.wizard.step_of', ['current' => $step, 'total' => 8]));
})->with(collect(Wizard::STEPS)->map(fn (string $key, int $step): array => [$step, $key])->values()->all());
