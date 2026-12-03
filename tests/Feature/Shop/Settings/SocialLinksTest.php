<?php

declare(strict_types=1);

use App\Livewire\Shop\Settings\SocialLinks;
use App\Models\Shop;
use App\Models\ShopMember;
use Livewire\Livewire;

beforeEach(function () {
    $this->shop = Shop::factory()->active()->create();
    $this->owner = ShopMember::factory()->for($this->shop)->owner()->create()->user;
    $this->staff = ShopMember::factory()->for($this->shop)->staff()->create()->user;
});

it('stores social links as canonical URLs', function () {
    Livewire::actingAs($this->owner)
        ->test(SocialLinks::class, ['shop' => $this->shop])
        ->set('instagram', '@barberia.demo')
        ->set('facebook', 'https://www.facebook.com/BarberiaDemo/')
        ->set('tiktok', '')
        ->set('whatsapp', '333 123 4567')
        ->call('save')
        ->assertHasNoErrors()
        ->assertSet('instagram', 'https://www.instagram.com/barberia.demo');

    // MySQL JSON does not keep key order.
    expect($this->shop->fresh()->social_links)->toEqual([
        'instagram' => 'https://www.instagram.com/barberia.demo',
        'facebook' => 'https://www.facebook.com/BarberiaDemo',
        'whatsapp' => 'https://wa.me/393331234567',
    ]);
});

it('clears social links', function () {
    $this->shop->forceFill(['social_links' => ['instagram' => 'https://www.instagram.com/x']])->save();

    Livewire::actingAs($this->owner)
        ->test(SocialLinks::class, ['shop' => $this->shop])
        ->assertSet('instagram', 'https://www.instagram.com/x')
        ->set('instagram', '')
        ->call('save')
        ->assertHasNoErrors();

    expect($this->shop->fresh()->social_links)->toBeNull();
});

it('rejects invalid social links', function (string $field, string $value) {
    Livewire::actingAs($this->owner)
        ->test(SocialLinks::class, ['shop' => $this->shop])
        ->set($field, $value)
        ->call('save')
        ->assertHasErrors($field);
})->with([
    ['instagram', 'https://evil.example.com/x'],
    ['tiktok', 'two words'],
    ['whatsapp', 'ciao'],
]);

it('re-authorises the save action', function () {
    $component = Livewire::actingAs($this->owner)->test(SocialLinks::class, ['shop' => $this->shop]);

    $this->actingAs($this->staff);

    $component->set('instagram', 'hacked')->call('save')->assertForbidden();
});
