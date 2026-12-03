<?php

declare(strict_types=1);

use App\Livewire\Shop\Settings\BusinessData;
use App\Models\Shop;
use App\Models\ShopMember;
use Livewire\Livewire;

beforeEach(function () {
    $this->shop = Shop::factory()->active()->create();
    $this->owner = ShopMember::factory()->for($this->shop)->owner()->create()->user;
    $this->staff = ShopMember::factory()->for($this->shop)->staff()->create()->user;
});

it('saves normalised business data', function () {
    Livewire::actingAs($this->owner)
        ->test(BusinessData::class, ['shop' => $this->shop])
        ->set('legal_name', 'Barberia Demo S.r.l.')
        ->set('vat_number', 'IT 12345678903')
        ->set('tax_code', 'rssmra85t10a562s')
        ->set('pec', 'Barberia@PEC.it')
        ->set('sdi_code', 'm5uxcr1')
        ->call('save')
        ->assertHasNoErrors()
        ->assertSet('vat_number', '12345678903');

    expect($this->shop->fresh())
        ->legal_name->toBe('Barberia Demo S.r.l.')
        ->vat_number->toBe('12345678903')
        ->tax_code->toBe('RSSMRA85T10A562S')
        ->pec->toBe('barberia@pec.it')
        ->sdi_code->toBe('M5UXCR1');
});

it('accepts all-empty business data', function () {
    $this->shop->forceFill(['vat_number' => '12345678903'])->save();

    Livewire::actingAs($this->owner)
        ->test(BusinessData::class, ['shop' => $this->shop])
        ->set('vat_number', '')
        ->call('save')
        ->assertHasNoErrors();

    expect($this->shop->fresh()->vat_number)->toBeNull();
});

it('rejects invalid business data', function (string $field, string $value) {
    Livewire::actingAs($this->owner)
        ->test(BusinessData::class, ['shop' => $this->shop])
        ->set($field, $value)
        ->call('save')
        ->assertHasErrors($field);
})->with([
    'partita IVA checksum' => ['vat_number', '12345678901'],
    'codice fiscale check character' => ['tax_code', 'RSSMRA85T10A562A'],
    'PEC' => ['pec', 'not-an-email'],
    'SDI length' => ['sdi_code', '123456'],
]);

it('re-authorises the save action', function () {
    $component = Livewire::actingAs($this->owner)->test(BusinessData::class, ['shop' => $this->shop]);

    $this->actingAs($this->staff);

    $component->set('legal_name', 'Hacked')->call('save')->assertForbidden();
});
