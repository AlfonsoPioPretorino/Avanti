<?php

declare(strict_types=1);

use App\Models\User;

dataset('admin pages', [
    'dashboard' => '/admin',
    'categories' => '/admin/categories',
    'audit log' => '/admin/audit-logs',
    'users' => '/admin/users',
]);

it('redirects guests to the admin login', function (string $url) {
    $this->get($url)->assertRedirect('/admin/login');
})->with('admin pages');

it('forbids regular users', function (string $url) {
    $this->actingAs(User::factory()->create())->get($url)->assertForbidden();
})->with('admin pages');

it('forbids blocked super admins', function (string $url) {
    $this->actingAs(User::factory()->superAdmin()->blocked()->create())->get($url)->assertForbidden();
})->with('admin pages');

it('lets super admins in', function (string $url) {
    $this->actingAs(User::factory()->superAdmin()->create())->get($url)->assertOk();
})->with('admin pages');

it('renders the panel in Italian with the Avanti brand and no font CDN', function () {
    $html = $this->actingAs(User::factory()->superAdmin()->create())->get('/admin/categories')
        ->assertOk()
        ->assertSee('images/brand/avanti-logo.svg', escape: false)
        ->assertSee('favicon.svg', escape: false)
        ->assertSee('Categorie')
        ->getContent();

    expect($html)
        ->not->toContain('fonts.bunny.net')
        ->not->toContain('fonts.googleapis.com');
});

it('shows the Italian Filament login page', function () {
    $this->get('/admin/login')->assertOk()->assertSee('Accedi');
});

it('has no create or edit routes for the audit log', function () {
    expect(Route::has('filament.admin.resources.audit-logs.index'))->toBeTrue()
        ->and(Route::has('filament.admin.resources.audit-logs.view'))->toBeTrue()
        ->and(Route::has('filament.admin.resources.audit-logs.create'))->toBeFalse()
        ->and(Route::has('filament.admin.resources.audit-logs.edit'))->toBeFalse();
});
