<?php

declare(strict_types=1);

use App\Models\User;

it('shows the login page in Italian', function (): void {
    $this->get(route('login'))
        ->assertOk()
        ->assertSee(__('auth.login.heading'))
        ->assertDontSee('auth.login.');

    expect(route('login', absolute: false))->toBe('/accedi');
});

it('logs in with valid credentials and logs out', function (): void {
    $user = User::factory()->create(['email' => 'mario@example.com']);

    $this->post(route('login.store'), ['email' => 'MARIO@example.com', 'password' => 'password'])
        ->assertRedirect('/');
    $this->assertAuthenticatedAs($user);

    $this->get('/')->assertSee(__('auth.nav.logout'))->assertDontSee(route('register'), false);

    $this->post(route('logout'))->assertRedirect('/');
    $this->assertGuest();
});

it('rejects a wrong password', function (): void {
    $user = User::factory()->create();

    $this->post(route('login.store'), ['email' => $user->email, 'password' => 'sbagliata'])
        ->assertSessionHasErrors(['email' => __('auth.failed')]);
    $this->assertGuest();
});

it('does not let a blocked user log in', function (): void {
    $user = User::factory()->blocked()->create();

    $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password'])
        ->assertSessionHasErrors(['email' => __('auth.blocked')]);
    $this->assertGuest();
});

it('does not let a soft-deleted user log in', function (): void {
    $user = User::factory()->create();
    $user->delete();

    $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password'])
        ->assertSessionHasErrors(['email' => __('auth.failed')]);
    $this->assertGuest();
});

it('throttles login after 5 failed attempts', function (): void {
    $user = User::factory()->create();

    foreach (range(1, 5) as $ignored) {
        $this->post(route('login.store'), ['email' => $user->email, 'password' => 'sbagliata'])
            ->assertSessionHasErrors('email');
    }

    $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password'])
        ->assertTooManyRequests();
    $this->assertGuest();
});

it('shows login/register links to guests', function (): void {
    $this->get('/')
        ->assertSee(route('login'), false)
        ->assertSee(route('register'), false);
});

it('uses Italian URL segments for the auth routes', function (string $name, array $params, string $path): void {
    expect(route($name, $params, absolute: false))->toBe($path);
})->with([
    ['login', [], '/accedi'],
    ['logout', [], '/esci'],
    ['register', [], '/registrati'],
    ['password.request', [], '/password-dimenticata'],
    ['password.email', [], '/password-dimenticata'],
    ['password.reset', ['token' => 'abc'], '/reimposta-password/abc'],
    ['password.update', [], '/reimposta-password'],
    ['verification.notice', [], '/email/verifica'],
    ['verification.send', [], '/email/verifica/invia'],
    ['user-profile-information.update', [], '/account/profilo'],
    ['user-password.update', [], '/account/password'],
]);

it('logs out a user who gets blocked while already logged in', function (): void {
    $user = User::factory()->create();
    $this->actingAs($user)->get(route('account.profile'))->assertOk();

    $user->forceFill(['blocked_at' => now()])->save();

    $this->get(route('account.profile'))
        ->assertRedirect(route('login'))
        ->assertSessionHasErrors(['email' => __('auth.blocked')]);
    $this->assertGuest();
});
