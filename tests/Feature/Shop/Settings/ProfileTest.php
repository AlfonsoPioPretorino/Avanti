<?php

declare(strict_types=1);

use App\Domain\Shop\PublicUrl;
use App\Livewire\Shop\Settings\Profile;
use App\Models\Category;
use App\Models\Shop;
use App\Models\ShopMember;
use Livewire\Livewire;

beforeEach(function () {
    $this->shop = Shop::factory()->active()->create(['slug' => 'barberia-demo']);
    $this->owner = ShopMember::factory()->for($this->shop)->owner()->create()->user;
    $this->staff = ShopMember::factory()->for($this->shop)->staff()->create()->user;
    $this->category = Category::factory()->create();
});

it('updates and normalises the profile', function () {
    Livewire::actingAs($this->owner)
        ->test(Profile::class, ['shop' => $this->shop])
        ->assertSet('name', $this->shop->name)
        ->assertSee(PublicUrl::for($this->shop))
        ->set('name', '  Barberia Nuova ')
        ->set('category_id', (string) $this->category->id)
        ->set('description', 'Tagli classici e moderni.')
        ->set('address_line', 'Via Roma 1')
        ->set('postal_code', '20121')
        ->set('city', 'Milano')
        ->set('province', 'mi')
        ->set('phone', '333 123 4567')
        ->set('email', 'Info@Barberia.IT')
        ->set('website', 'www.barberia.it')
        ->call('save')
        ->assertHasNoErrors()
        ->assertDispatched('toast')
        ->assertSet('website', 'https://www.barberia.it');

    expect($this->shop->fresh())
        ->name->toBe('Barberia Nuova')
        ->category_id->toBe($this->category->id)
        ->province->toBe('MI')
        ->phone->toBe('+393331234567')
        ->email->toBe('info@barberia.it')
        ->website->toBe('https://www.barberia.it')
        ->slug->toBe('barberia-demo');
});

it('validates the profile', function (string $field, string $value) {
    Livewire::actingAs($this->owner)
        ->test(Profile::class, ['shop' => $this->shop])
        ->set($field, $value)
        ->call('save')
        ->assertHasErrors($field);
})->with([
    'name required' => ['name', ''],
    'unknown category' => ['category_id', '999999'],
    'postal code letters' => ['postal_code', '2012A'],
    'postal code length' => ['postal_code', '2012'],
    'province length' => ['province', 'MIL'],
    'province digits' => ['province', 'M1'],
    'phone' => ['phone', '12'],
    'email' => ['email', 'not-an-email'],
    'website' => ['website', 'https://'],
]);

it('lets blank optional fields be cleared', function () {
    Livewire::actingAs($this->owner)
        ->test(Profile::class, ['shop' => $this->shop])
        ->set('phone', '')
        ->set('website', '')
        ->set('province', '')
        ->call('save')
        ->assertHasNoErrors();

    expect($this->shop->fresh())->phone->toBeNull()->website->toBeNull()->province->toBeNull();
});

it('re-authorises the save action', function () {
    $component = Livewire::actingAs($this->owner)->test(Profile::class, ['shop' => $this->shop]);

    $this->actingAs($this->staff);

    $component->set('name', 'Hacked')->call('save')->assertForbidden();

    expect($this->shop->fresh()->name)->not->toBe('Hacked');
});

it('forbids staff from mounting the component', function () {
    Livewire::actingAs($this->staff)->test(Profile::class, ['shop' => $this->shop])->assertForbidden();
});

it('does not let the client change the locked shop', function () {
    $other = Shop::factory()->active()->create();

    Livewire::actingAs($this->owner)
        ->test(Profile::class, ['shop' => $this->shop])
        ->set('shop', $other);
})->throws(Exception::class);
