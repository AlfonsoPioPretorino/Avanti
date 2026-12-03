<?php

declare(strict_types=1);

use Illuminate\Support\Carbon;

it('runs the app in UTC', function (): void {
    expect(config('app.timezone'))->toBe('UTC')
        ->and(date_default_timezone_get())->toBe('UTC');
});

it('uses Italian as default locale', function (): void {
    expect(app()->getLocale())->toBe('it')
        ->and(config('app.fallback_locale'))->toBe('it')
        ->and(config('app.faker_locale'))->toBe('it_IT')
        ->and(Carbon::getLocale())->toBe('it');
});

it('starts the week on Monday for the Italian locale', function (): void {
    expect(Carbon::parse('2026-12-03')->locale('it')->startOfWeek()->toDateString())->toBe('2026-11-30');
});
