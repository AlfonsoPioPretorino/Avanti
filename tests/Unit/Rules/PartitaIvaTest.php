<?php

declare(strict_types=1);

use App\Rules\PartitaIva;
use Illuminate\Support\Facades\Validator;

it('accepts valid partite IVA', function (string $value) {
    expect(PartitaIva::isValid($value))->toBeTrue();
})->with([
    'textbook sample' => '12345678903',
    'public body (Agenzia delle Entrate)' => '06363391001',
    'synthetic' => '98765432103',
    'leading zeros' => '00000000018',
    'with IT prefix and spaces' => 'IT 1234 5678 903',
    'lowercase prefix' => 'it12345678903',
]);

it('rejects invalid partite IVA', function (string $value) {
    expect(PartitaIva::isValid($value))->toBeFalse();
})->with([
    'wrong check digit' => '12345678901',
    'too short' => '1234567890',
    'too long' => '123456789031',
    'letters' => '1234567890A',
    'all zeros' => '00000000000',
    'empty' => '',
]);

it('normalises spaces and the IT prefix', function () {
    expect(PartitaIva::normalise(' IT 0636 3391 001 '))->toBe('06363391001');
});

it('fails validation with an Italian message', function () {
    $validator = Validator::make(['vat' => '12345678901'], ['vat' => [new PartitaIva]]);

    expect($validator->fails())->toBeTrue()
        ->and($validator->errors()->first('vat'))->toBe(__('settings.validation.partita_iva'));
});
