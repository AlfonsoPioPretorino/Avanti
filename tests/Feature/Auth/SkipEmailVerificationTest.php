<?php

declare(strict_types=1);

use App\Models\User;
use App\Support\EmailVerification;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Support\Facades\Notification;

/*
 * AVANTI_SKIP_EMAIL_VERIFICATION (config avanti.skip_email_verification): no verification link needed while
 * there is no e-mail service. Never in production.
 */

beforeEach(function () {
    Notification::fake();
    $this->registration = [
        'first_name' => 'Mario', 'last_name' => 'Rossi', 'email' => 'mario.rossi@example.com',
        'password' => 'segreta123', 'password_confirmation' => 'segreta123',
        'accept_terms' => '1', 'accept_privacy' => '1',
    ];
});

it('is off by default: new accounts must click the link', function () {
    $this->post(route('register.store'), $this->registration)->assertRedirect('/email/verifica');

    expect(User::sole()->hasVerifiedEmail())->toBeFalse();
    Notification::assertSentTo(User::sole(), VerifyEmail::class);
});

it('creates new accounts verified, without e-mailing a link', function () {
    config(['avanti.skip_email_verification' => true]);

    $this->post(route('register.store'), $this->registration)->assertRedirect();

    $user = User::sole();
    expect($user->hasVerifiedEmail())->toBeTrue();
    Notification::assertNothingSent();

    // Pages behind `verified` open straight away.
    $this->actingAs($user)->get(route('account.appointments.index'))->assertOk();
});

it('keeps the account verified when the e-mail changes', function () {
    config(['avanti.skip_email_verification' => true]);
    $user = User::factory()->create(['first_name' => 'Mario', 'last_name' => 'Rossi']);

    $this->actingAs($user)->put(route('user-profile-information.update'), [
        'first_name' => 'Mario', 'last_name' => 'Rossi', 'email' => 'nuova@example.com',
    ])->assertSessionHasNoErrors();

    expect($user->fresh()->email)->toBe('nuova@example.com')
        ->and($user->fresh()->hasVerifiedEmail())->toBeTrue();
    Notification::assertNothingSent();
});

it('verifies an account still waiting for the link when it logs in', function () {
    $user = User::factory()->unverified()->create(['email' => 'attesa@example.com']);
    config(['avanti.skip_email_verification' => true]);

    $this->post(route('login.store'), ['email' => 'attesa@example.com', 'password' => 'password'])->assertRedirect();

    expect($user->fresh()->hasVerifiedEmail())->toBeTrue();
});

it('is ignored in production', function () {
    config(['avanti.skip_email_verification' => true]);
    app()->detectEnvironment(fn () => 'production');

    expect(EmailVerification::skipped())->toBeFalse()
        ->and(EmailVerification::skipFor(User::factory()->unverified()->create()))->toBeFalse();

    app()->detectEnvironment(fn () => 'testing');
});
