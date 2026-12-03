<?php

declare(strict_types=1);

it('shows the placeholder legal pages', function (string $routeName, string $path, string $titleKey): void {
    expect(route($routeName, absolute: false))->toBe($path);

    $this->get(route($routeName))
        ->assertOk()
        ->assertSee(__($titleKey))
        ->assertSee(__('legal.in_preparation'))
        ->assertSee('01/12/2026');
})->with([
    ['legal.terms', '/termini', 'legal.terms.title'],
    ['legal.privacy', '/privacy', 'legal.privacy.title'],
]);
