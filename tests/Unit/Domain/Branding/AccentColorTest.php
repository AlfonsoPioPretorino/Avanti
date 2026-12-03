<?php

declare(strict_types=1);

use App\Domain\Branding\AccentColor;

it('computes WCAG contrast ratios', function (string $colour, float $expected) {
    expect(round(AccentColor::contrastRatio($colour, '#FFFFFF'), 2))->toBe($expected);
})->with([
    'black' => ['#000000', 21.0],
    'white' => ['#FFFFFF', 1.0],
    'brand-700' => ['#C2372E', 5.41],
    'brand-800' => ['#A12D26', 7.19],
    'brand-600' => ['#D9433A', 4.36],
    'brand-500' => ['#F47B45', 2.7],
]);

it('is symmetric', function () {
    expect(AccentColor::contrastRatio('#1E2340', '#FBF5EE'))->toBe(AccentColor::contrastRatio('#FBF5EE', '#1E2340'));
});

it('keeps accessible colours and falls back otherwise', function (?string $colour, string $expected) {
    expect(AccentColor::effective($colour))->toBe($expected);
})->with([
    'dark blue' => ['#1E3A8A', '#1E3A8A'],
    'lowercase is uppercased' => ['#1e2340', '#1E2340'],
    'exactly brand-700' => ['#C2372E', '#C2372E'],
    'too light (yellow)' => ['#FFD400', AccentColor::FALLBACK],
    'too light (brand-600, 4.36:1)' => ['#D9433A', AccentColor::FALLBACK],
    'null' => [null, AccentColor::FALLBACK],
    'invalid' => ['red', AccentColor::FALLBACK],
    'short hex' => ['#FFF', AccentColor::FALLBACK],
]);

it('treats 4.5:1 as the threshold', function () {
    // #767676 is the classic lightest grey passing AA on white (4.54:1); #777777 fails (4.48:1).
    expect(AccentColor::isAccessible('#767676'))->toBeTrue()
        ->and(AccentColor::isAccessible('#777777'))->toBeFalse();
});

it('normalises hex input', function (?string $input, ?string $expected) {
    expect(AccentColor::normalise($input))->toBe($expected);
})->with([
    ['#c2372e', '#C2372E'],
    ['c2372e', '#C2372E'],
    [' #C2372E ', '#C2372E'],
    ['#C2372', null],
    ['', null],
    [null, null],
]);

it('throws on invalid colours when computing luminance', function () {
    AccentColor::relativeLuminance('blue');
})->throws(InvalidArgumentException::class);
