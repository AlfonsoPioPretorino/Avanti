<?php

declare(strict_types=1);

use App\Rules\CodiceFiscale;
use Illuminate\Support\Facades\Validator;

/*
| Personal codes below are synthetic (made-up names/dates) with check characters computed per the
| official algorithm; RSSMRA85T10A562S is the fictitious example used in the specification itself.
*/

it('accepts valid personal codes', function (string $value) {
    expect(CodiceFiscale::isValid($value))->toBeTrue();
})->with([
    'specification example' => 'RSSMRA85T10A562S',
    'synthetic, female (day + 40)' => 'VRDLCU90E52F205D',
    'synthetic, male' => 'BNCGNN75C14L219C',
    'omocodia in the municipality code' => 'VRDLCU90E52F2RST',
    'omocodia in the day as well' => 'VRDLCU90E5NF2RSI',
    'lowercase with spaces' => 'rss mra 85t10 a562s',
]);

it('accepts the 11-digit numeric code of a company', function () {
    expect(CodiceFiscale::isValid('06363391001'))->toBeTrue()
        ->and(CodiceFiscale::isValid('06363391002'))->toBeFalse();
});

it('rejects invalid codes', function (string $value) {
    expect(CodiceFiscale::isValid($value))->toBeFalse();
})->with([
    'wrong check character' => 'RSSMRA85T10A562A',
    'invalid month letter' => 'RSSMRA85F10A562S',
    'day out of range' => 'RSSMRA85T35A562S',
    'too short' => 'RSSMRA85T10A562',
    'digits in the surname' => 'RS1MRA85T10A562S',
    'empty' => '',
]);

it('fails validation with an Italian message', function () {
    $validator = Validator::make(['cf' => 'RSSMRA85T10A562A'], ['cf' => [new CodiceFiscale]]);

    expect($validator->errors()->first('cf'))->toBe(__('settings.validation.codice_fiscale'));
});
