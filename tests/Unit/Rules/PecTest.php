<?php

declare(strict_types=1);

use App\Rules\Pec;
use Illuminate\Support\Facades\Validator;

it('accepts valid addresses on any domain', function (string $value) {
    expect(Pec::isValid($value))->toBeTrue();
})->with(['barberia@pec.it', 'info@legalmail.it', ' Studio.Rossi@PEC.example.com ']);

it('rejects invalid addresses', function (string $value) {
    expect(Pec::isValid($value))->toBeFalse();
})->with(['barberia', 'barberia@', '@pec.it', 'a b@pec.it']);

it('fails validation with an Italian message', function () {
    $validator = Validator::make(['pec' => 'nope'], ['pec' => [new Pec]]);

    expect($validator->errors()->first('pec'))->toBe(__('settings.validation.pec'));
});
