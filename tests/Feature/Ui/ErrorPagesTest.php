<?php

declare(strict_types=1);

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;

beforeEach(function () {
    config(['app.debug' => false]);

    // Outside the `web` group on purpose: error pages must not need a session.
    Route::get('/_test/abort/{code}', fn (int $code) => abort($code))->whereNumber('code');
    Route::get('/_test/abort-message', fn () => abort(403, 'Internal detail #42'));
    Route::get('/_test/suspended', fn () => abort(403, __('shop.errors.suspended')));
    Route::get('/_test/unauthorized', fn () => throw new AuthorizationException);
    Route::get('/_test/throttled', fn () => abort(429, '', ['Retry-After' => 120]));
    Route::get('/_test/crash', fn () => throw new RuntimeException('SQLSTATE secret details'));
});

it('renders a branded Italian page for each error status', function (int $code, string $title) {
    $this->get("/_test/abort/{$code}")
        ->assertStatus($code)
        ->assertSee($title)
        ->assertSee(__("errors.{$code}.message"))
        ->assertSee('images/brand/avanti-logo.svg', escape: false)
        ->assertSee('<html lang="it">', escape: false)
        ->assertSee('noindex', escape: false);
})->with([
    '403' => [403, 'Accesso non consentito'],
    '404' => [404, 'Pagina non trovata'],
    '419' => [419, 'Sessione scaduta'],
    '429' => [429, 'Troppe richieste'],
    '500' => [500, 'Qualcosa è andato storto'],
    '503' => [503, 'Torniamo subito'],
]);

it('shows the 404 page with a search form for unknown URLs', function () {
    $this->get('/questa-pagina-non-esiste')
        ->assertNotFound()
        ->assertSee('Pagina non trovata')
        ->assertSee('action="'.route('search').'"', escape: false)
        ->assertSee('name="q"', escape: false)
        ->assertSee(__('errors.actions.home'));
});

it('renders every error page without the database, Vite or a session', function (int $code) {
    $queries = 0;
    DB::listen(function () use (&$queries) {
        $queries++;
    });

    $html = view("errors.{$code}", ['exception' => null])->render();

    expect($queries)->toBe(0)
        ->and($html)->not->toContain('/build/')
        ->not->toContain('livewire')
        ->not->toContain('csrf-token');
})->with([403, 404, 419, 429, 500, 503]);

it('hides the details of unexpected errors', function () {
    $this->get('/_test/crash')
        ->assertStatus(500)
        ->assertSee('Qualcosa è andato storto')
        ->assertDontSee('SQLSTATE');
});

it('shows translated domain messages on 403 and hides anything else', function () {
    $this->get('/_test/suspended')->assertForbidden()->assertSee(__('shop.errors.suspended'));

    $this->get('/_test/abort-message')->assertForbidden()
        ->assertSee(__('errors.403.message'))
        ->assertDontSee('Internal detail');

    $this->get('/_test/unauthorized')->assertForbidden()
        ->assertSee(__('errors.403.message'))
        ->assertDontSee('This action is unauthorized');
});

it('tells throttled users when they can retry', function () {
    $this->get('/_test/throttled')
        ->assertStatus(429)
        ->assertSee(__('errors.429.retry', ['minutes' => 2]));
});
