<?php

declare(strict_types=1);

it('renders the home page with the public layout', function () {
    $this->get(route('home'))
        ->assertOk()
        ->assertSee('<html lang="it">', false)
        ->assertSee('images/brand/avanti-logo.svg', false)
        ->assertSee('favicon.svg', false)
        ->assertSee('apple-touch-icon.png', false)
        ->assertSee('<meta name="theme-color"', false)
        ->assertSee(__('ui.skip_to_content'))
        ->assertSee(__('ui.home_page.tagline'))
        ->assertSee('aria-live="polite"', false)
        ->assertDontSee('ui.home_page');
});

it('renders the components showcase in local/testing', function () {
    $response = $this->get('/_ui')->assertOk();

    $response
        ->assertSee('<title>'.__('ui.showcase.title').' · Avanti</title>', false)
        ->assertSee(__('ui.nav.calendar'))                  // shop layout nav
        ->assertSee(__('ui.showcase.primary'))              // button
        ->assertSee('id="field-email"', false)              // input
        ->assertSee(__('ui.showcase.error_example'))        // input error
        ->assertSee('<select', false)                       // select
        ->assertSee('rounded-2xl', false)                   // card
        ->assertSee('role="dialog"', false)                 // modal
        ->assertSee('x-trap.inert.noscroll', false)
        ->assertSee(__('ui.status.no_show'))                // badge
        ->assertSee('x-on:toast.window', false)             // toast
        ->assertDontSee('ui.showcase.');

    expect(route('dev.ui', absolute: false))->toBe('/_ui');
});

it('uses translations for every key referenced in the shop layout', function () {
    expect(__('ui.nav.shop'))->not->toBe('ui.nav.shop')
        ->and(__('ui.close'))->toBe('Chiudi');
});
