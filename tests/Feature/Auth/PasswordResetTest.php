<?php

declare(strict_types=1);

use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;

it('shows the forgot password page', function (): void {
    $this->get(route('password.request'))->assertOk()->assertSee(__('auth.forgot.heading'));
});

it('sends a reset link and resets the password', function (): void {
    Notification::fake();
    $user = User::factory()->create();

    $this->post(route('password.email'), ['email' => $user->email])
        ->assertSessionHas('status', __('passwords.sent'));

    $token = null;
    Notification::assertSentTo($user, ResetPassword::class, function (ResetPassword $notification) use (&$token): bool {
        $token = $notification->token;

        return true;
    });

    $this->get(route('password.reset', ['token' => $token, 'email' => $user->email]))
        ->assertOk()
        ->assertSee(__('auth.reset.heading'));

    $this->post(route('password.update'), [
        'token' => $token,
        'email' => $user->email,
        'password' => 'nuovapass123',
        'password_confirmation' => 'nuovapass123',
    ])->assertRedirect(route('login'))->assertSessionHasNoErrors();

    expect(Hash::check('nuovapass123', $user->fresh()->password))->toBeTrue();
});

it('rejects an invalid reset token', function (): void {
    $user = User::factory()->create();

    $this->post(route('password.update'), [
        'token' => 'non-valido',
        'email' => $user->email,
        'password' => 'nuovapass123',
        'password_confirmation' => 'nuovapass123',
    ])->assertSessionHasErrors(['email' => __('passwords.token')]);
});

it('rate limits reset link requests per IP', function (): void {
    Notification::fake();

    foreach (range(1, 5) as $i) {
        $this->post(route('password.email'), ['email' => "nobody{$i}@example.com"]);
    }

    $this->post(route('password.email'), ['email' => 'nobody6@example.com'])->assertTooManyRequests();
});

it('sends the reset mail in Italian', function (): void {
    $mail = (new ResetPassword('token'))->toMail(User::factory()->create());

    expect($mail->subject)->toBe('Reimposta la tua password')
        ->and($mail->actionText)->toBe('Reimposta password');
});
