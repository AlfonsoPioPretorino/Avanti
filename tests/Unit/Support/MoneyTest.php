<?php

declare(strict_types=1);

use App\Support\Money;

it('formats integer cents as "€ 1.234,56"', function (int $cents, string $expected): void {
    expect(Money::format($cents))->toBe($expected);
})->with([
    'zero' => [0, '€ 0,00'],
    'five cents' => [5, '€ 0,05'],
    'one euro' => [100, '€ 1,00'],
    'thousands' => [123456, '€ 1.234,56'],
    'one million' => [100000000, '€ 1.000.000,00'],
    'negative' => [-123456, '-€ 1.234,56'],
    'negative small' => [-5, '-€ 0,05'],
    'int max' => [PHP_INT_MAX, '€ 92.233.720.368.547.758,07'],
    'int min' => [PHP_INT_MIN, '-€ 92.233.720.368.547.758,08'],
]);

it('uses a regular ASCII space after the euro sign', function (): void {
    expect(Money::format(100))->toBe("\u{20AC}\u{0020}1,00");
});

it('rejects floats', function (): void {
    /** @phpstan-ignore argument.type */
    Money::format(12.5);
})->throws(TypeError::class);

it('parses Italian user input into cents', function (string $input, int $expected): void {
    expect(Money::parse($input))->toBe($expected);
})->with([
    ['12', 1200],
    ['12,5', 1250],
    ['12,50', 1250],
    ['0,05', 5],
    ['0', 0],
    ['1234,56', 123456],
    ['1.234,56', 123456],
    ['1.000.000', 100000000],
    ['  12,50  ', 1250],
    ['€ 12,50', 1250],
    ['12,50 €', 1250],
    ["€\u{00A0}1.234,56", 123456],
    ['007', 700],
]);

it('returns null for invalid input', function (string $input): void {
    expect(Money::parse($input))->toBeNull();
})->with([
    '',
    '   ',
    'abc',
    '12.50',
    '1.23',
    '1.2345,00',
    '12,345',
    '12,',
    ',50',
    '-12,50',
    '12,50,00',
    '1 234,56',
    '12e3',
    '99999999999999',
]);
