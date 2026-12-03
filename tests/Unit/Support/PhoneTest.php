<?php

declare(strict_types=1);

use App\Support\Phone;

it('normalises phone numbers to E.164 with default region IT', function (string $raw, string $expected): void {
    expect(Phone::toE164($raw))->toBe($expected);
})->with([
    'mobile' => ['333 1234567', '+393331234567'],
    'mobile with dashes' => ['333-123-4567', '+393331234567'],
    'landline Rome' => ['06 1234 5678', '+390612345678'],
    'already +39' => ['+39 333 1234567', '+393331234567'],
    '0039 prefix' => ['0039 333 1234567', '+393331234567'],
    'foreign UK kept' => ['+44 20 7946 0958', '+442079460958'],
]);

it('formats phone numbers for display in international format', function (string $raw, string $expected): void {
    expect(Phone::formatInternational($raw))->toBe($expected);
})->with([
    ['3331234567', '+39 333 123 4567'],
    ['+393331234567', '+39 333 123 4567'],
    ['06 1234 5678', '+39 06 1234 5678'],
    ['+442079460958', '+44 20 7946 0958'],
]);

it('returns null for invalid input', function (?string $raw): void {
    expect(Phone::toE164($raw))->toBeNull()
        ->and(Phone::formatInternational($raw))->toBeNull();
})->with([
    'null' => [null],
    'empty' => [''],
    'blank' => ['   '],
    'garbage' => ['not a phone'],
    'too short' => ['123'],
    'too long' => ['333 1234567 1234567'],
]);
