<?php

declare(strict_types=1);

use App\Models\AuditLog;
use App\Models\User;

it('promotes a verified user and audits it', function () {
    $user = User::factory()->create(['email' => 'mario@avanti.test']);

    $this->artisan('avanti:make-super-admin', ['email' => 'Mario@Avanti.test'])
        ->expectsOutputToContain('mario@avanti.test ora è Super Admin.')
        ->assertSuccessful();

    expect($user->refresh()->is_super_admin)->toBeTrue();

    $log = AuditLog::query()->where('action', 'user.super_admin_granted')->sole();
    expect($log->subject_id)->toBe($user->id)
        ->and($log->actor_user_id)->toBeNull()
        ->and($log->ip)->toBeNull()
        ->and($log->changes)->toBe(['is_super_admin' => [false, true]]);
});

it('revokes super admin rights and audits it', function () {
    $user = User::factory()->superAdmin()->create(['email' => 'ada@avanti.test']);

    $this->artisan('avanti:make-super-admin', ['email' => 'ada@avanti.test', '--revoke' => true])
        ->expectsOutputToContain('non è più Super Admin')
        ->assertSuccessful();

    expect($user->refresh()->is_super_admin)->toBeFalse()
        ->and(AuditLog::query()->where('action', 'user.super_admin_revoked')->sole()->changes)
        ->toBe(['is_super_admin' => [true, false]]);
});

it('fails for an unknown email', function () {
    $this->artisan('avanti:make-super-admin', ['email' => 'nobody@avanti.test'])
        ->expectsOutputToContain('Nessun utente trovato')
        ->assertFailed();

    expect(AuditLog::query()->count())->toBe(0);
});

it('refuses to promote an unverified user', function () {
    $user = User::factory()->unverified()->create(['email' => 'new@avanti.test']);

    $this->artisan('avanti:make-super-admin', ['email' => 'new@avanti.test'])->assertFailed();

    expect($user->refresh()->is_super_admin)->toBeFalse()
        ->and(AuditLog::query()->count())->toBe(0);
});

it('is a no-op when the user is already a super admin', function () {
    User::factory()->superAdmin()->create(['email' => 'ada@avanti.test']);

    $this->artisan('avanti:make-super-admin', ['email' => 'ada@avanti.test'])
        ->expectsOutputToContain('è già Super Admin')
        ->assertSuccessful();

    expect(AuditLog::query()->count())->toBe(0);
});
