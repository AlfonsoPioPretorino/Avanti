<?php

declare(strict_types=1);

use App\Enums\ConsentType;
use App\Models\Consent;
use App\Models\User;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Support\Facades\Notification;

function registrationPayload(array $overrides = []): array
{
    return array_merge([
        'first_name' => 'Mario',
        'last_name' => 'Rossi',
        'email' => 'Mario.Rossi@Example.com',
        'phone' => '333 123 4567',
        'password' => 'segreta123',
        'password_confirmation' => 'segreta123',
        'accept_terms' => '1',
        'accept_privacy' => '1',
    ], $overrides);
}

it('shows the registration form with links to the legal pages', function (): void {
    $this->get('/registrati')
        ->assertOk()
        ->assertSee(__('auth.register.heading'))
        ->assertSee(route('legal.terms'), false)
        ->assertSee(route('legal.privacy'), false)
        ->assertDontSee('auth.register.');
});

it('registers a user with terms and privacy consents', function (): void {
    Notification::fake();

    $this->withHeader('User-Agent', 'PestBrowser/1.0')
        ->post(route('register.store'), registrationPayload())
        ->assertRedirect('/email/verifica');

    $user = User::sole();
    expect($user->first_name)->toBe('Mario')
        ->and($user->email)->toBe('mario.rossi@example.com')
        ->and($user->phone)->toBe('+393331234567')
        ->and($user->email_verified_at)->toBeNull();
    $this->assertAuthenticatedAs($user);

    $consents = $user->consents()->get();
    expect($consents)->toHaveCount(2)
        ->and($consents->pluck('type')->all())->toEqualCanonicalizing([ConsentType::Terms, ConsentType::Privacy])
        ->and($consents->every(fn (Consent $c): bool => $c->granted
            && $c->document_version === '2026-12-01'
            && $c->ip === '127.0.0.1'
            && $c->user_agent === 'PestBrowser/1.0'
            && $c->created_at !== null))->toBeTrue()
        ->and($user->hasGrantedConsent(ConsentType::Marketing))->toBeFalse();

    Notification::assertSentTo($user, VerifyEmail::class);
});

it('records marketing consent only when ticked', function (): void {
    $this->post(route('register.store'), registrationPayload(['accept_marketing' => '1']))->assertRedirect();

    $user = User::sole();
    expect($user->consents()->count())->toBe(3)
        ->and($user->hasGrantedConsent(ConsentType::Marketing))->toBeTrue();
});

it('requires terms and privacy consents', function (string $field): void {
    $this->from('/registrati')
        ->post(route('register.store'), registrationPayload([$field => null]))
        ->assertRedirect('/registrati')
        ->assertSessionHasErrors($field);

    expect(User::count())->toBe(0)
        ->and(Consent::count())->toBe(0);
})->with(['accept_terms', 'accept_privacy']);

it('allows registering without a phone', function (): void {
    $this->post(route('register.store'), registrationPayload(['phone' => '']))->assertSessionHasNoErrors();

    expect(User::sole()->phone)->toBeNull();
});

it('normalises international phone numbers to E.164', function (): void {
    $this->post(route('register.store'), registrationPayload(['phone' => '+41 44 668 18 00']))->assertSessionHasNoErrors();

    expect(User::sole()->phone)->toBe('+41446681800');
});

it('rejects an invalid phone, a duplicate email and a weak password with Italian messages', function (): void {
    User::factory()->create(['email' => 'mario.rossi@example.com']);

    $this->post(route('register.store'), registrationPayload([
        'phone' => '123',
        'password' => 'corta',
        'password_confirmation' => 'corta',
    ]))->assertSessionHasErrors([
        'phone' => __('validation.phone', ['attribute' => 'telefono']),
        'email' => __('validation.custom.email.unique'),
        'password',
    ]);
});

it('rate limits registration attempts per IP', function (): void {
    foreach (range(1, 5) as $i) {
        $this->post(route('register.store'), registrationPayload(['email' => "user{$i}@example.com"]));
        auth()->logout();
    }

    $this->post(route('register.store'), registrationPayload(['email' => 'user6@example.com']))
        ->assertTooManyRequests();
});
