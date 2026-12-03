<?php

declare(strict_types=1);

use App\Rules\CodiceSdi;

it('accepts 7 alphanumeric characters, including 0000000', function (string $value) {
    expect(CodiceSdi::isValid($value))->toBeTrue();
})->with(['0000000', 'M5UXCR1', 'm5uxcr1', 'ABC 1234']);

it('rejects anything else', function (string $value) {
    expect(CodiceSdi::isValid($value))->toBeFalse();
})->with(['000000', '00000000', 'ABC-123', 'ÀBC1234', '']);

it('normalises to uppercase without spaces', function () {
    expect(CodiceSdi::normalise(' m5u xcr1 '))->toBe('M5UXCR1');
});
