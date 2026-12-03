<?php

declare(strict_types=1);

use App\Enums\ConsentType;
use App\Models\Consent;
use App\Models\User;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;

function profilePayload(User $user, array $overrides = []): array
{
    return array_merge([
        'first_name' => $user->first_name,
        'last_name' => $user->last_name,
        'email' => $user->email,
        'phone' => '',
        'notify_reminders' => '1',
        'marketing' => '0',
    ], $overrides);
}

it('requires login for account pages', function (string $routeName): void {
    $this->get(route($routeName))->assertRedirect(route('login'));
})->with(['account.profile', 'account.password']);

it('shows the profile and password pages', function (): void {
    $user = User::factory()->create(['phone' => '+393331234567']);

    $this->actingAs($user)->get(route('account.profile'))
        ->assertOk()
        ->assertSee(__('account.profile.title'))
        ->assertSee('+39 333 123 4567')
        ->assertDontSee('account.profile.');

    $this->actingAs($user)->get(route('account.password'))
        ->assertOk()
        ->assertSee(__('account.password.title'));

    expect(route('account.profile', absolute: false))->toBe('/account/profilo')
        ->and(route('account.password', absolute: false))->toBe('/account/password');
});

it('updates the profile', function (): void {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->from(route('account.profile'))
        ->put(route('user-profile-information.update'), profilePayload($user, [
            'first_name' => 'Giulia',
            'phone' => '06 1234 5678',
            'notify_reminders' => '0',
        ]))
        ->assertRedirect(route('account.profile'))
        ->assertSessionHasNoErrors()
        ->assertSessionHas('status', 'profile-information-updated');

    $user->refresh();
    expect($user->first_name)->toBe('Giulia')
        ->and($user->phone)->toBe('+390612345678')
        ->and($user->notify_reminders)->toBeFalse()
        ->and($user->hasVerifiedEmail())->toBeTrue()
        ->and(Consent::count())->toBe(0);
});

it('resets verification and resends the link when the email changes', function (): void {
    Notification::fake();
    $user = User::factory()->create();

    $this->actingAs($user)
        ->put(route('user-profile-information.update'), profilePayload($user, ['email' => 'Nuova@Example.com']))
        ->assertSessionHasNoErrors();

    $user->refresh();
    expect($user->email)->toBe('nuova@example.com')
        ->and($user->email_verified_at)->toBeNull();
    Notification::assertSentTo($user, VerifyEmail::class);
});

it('rejects an email used by another user', function (): void {
    $other = User::factory()->create();
    $user = User::factory()->create();

    $this->actingAs($user)
        ->put(route('user-profile-information.update'), profilePayload($user, ['email' => $other->email]))
        ->assertSessionHasErrors('email');
});

it('appends a consent row when marketing is toggled', function (): void {
    $user = User::factory()->create();

    $this->actingAs($user)->put(route('user-profile-information.update'), profilePayload($user, ['marketing' => '1']));
    expect($user->hasGrantedConsent(ConsentType::Marketing))->toBeTrue();

    // Saving again without changes does not add rows.
    $this->actingAs($user)->put(route('user-profile-information.update'), profilePayload($user, ['marketing' => '1']));
    expect($user->consents()->count())->toBe(1);

    $this->travel(1)->seconds();
    $this->actingAs($user)->put(route('user-profile-information.update'), profilePayload($user, ['marketing' => '0']));

    expect($user->consents()->where('type', ConsentType::Marketing)->orderBy('id')->pluck('granted')->all())->toBe([true, false])
        ->and($user->hasGrantedConsent(ConsentType::Marketing))->toBeFalse();
});

it('changes the password only with the current one', function (): void {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->put(route('user-password.update'), [
            'current_password' => 'sbagliata',
            'password' => 'nuovapass123',
            'password_confirmation' => 'nuovapass123',
        ])
        ->assertSessionHasErrors(['current_password' => __('validation.custom.current_password.current_password')]);

    expect(Hash::check('password', $user->fresh()->password))->toBeTrue();

    $this->actingAs($user)
        ->put(route('user-password.update'), [
            'current_password' => 'password',
            'password' => 'nuovapass123',
            'password_confirmation' => 'nuovapass123',
        ])
        ->assertSessionHasNoErrors()
        ->assertSessionHas('status', 'password-updated');

    expect(Hash::check('nuovapass123', $user->fresh()->password))->toBeTrue();
});

it('keeps consents append-only', function (): void {
    $consent = Consent::factory()->create();

    expect(fn () => $consent->update(['granted' => false]))->toThrow(LogicException::class);
});
