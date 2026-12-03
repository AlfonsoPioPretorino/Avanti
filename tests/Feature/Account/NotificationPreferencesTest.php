<?php

declare(strict_types=1);

use App\Actions\Consent\RecordConsent;
use App\Enums\ConsentType;
use App\Models\User;

// Notification preferences live in the "Preferenze" card of /account/profilo (docs/01-PRODUCT-SPEC.md §4.8).

function preferencesPayload(User $user, array $overrides = []): array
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

it('shows the current preferences on the profile page', function (): void {
    $user = User::factory()->create(['notify_reminders' => false]);

    $this->actingAs($user)->get(route('account.profile'))
        ->assertOk()
        ->assertSee(__('account.profile.preferences'))
        ->assertSee(__('account.profile.notify_reminders'))
        ->assertSee(__('account.profile.marketing'));
});

it('turns reminders off and on', function (): void {
    $user = User::factory()->create();

    $this->actingAs($user)->put(route('user-profile-information.update'), preferencesPayload($user, ['notify_reminders' => '0']))
        ->assertSessionHasNoErrors();
    expect($user->fresh()->notify_reminders)->toBeFalse();

    $this->actingAs($user)->put(route('user-profile-information.update'), preferencesPayload($user, ['notify_reminders' => '1']));
    expect($user->fresh()->notify_reminders)->toBeTrue();
});

it('appends marketing consent rows with the current document version, request ip and user agent', function (): void {
    config(['avanti.legal.marketing_version' => '2027-01-15']);
    $user = User::factory()->create();

    $this->actingAs($user)
        ->withHeader('User-Agent', 'TestBrowser/1.0')
        ->put(route('user-profile-information.update'), preferencesPayload($user, ['marketing' => '1']));
    $this->travel(1)->seconds();
    $this->actingAs($user)->put(route('user-profile-information.update'), preferencesPayload($user, ['marketing' => '0']));

    $rows = $user->consents()->orderBy('id')->get();

    expect($rows)->toHaveCount(2)
        ->and($rows->pluck('type')->all())->toBe([ConsentType::Marketing, ConsentType::Marketing])
        ->and($rows->pluck('granted')->all())->toBe([true, false])
        ->and($rows->pluck('document_version')->unique()->all())->toBe(['2027-01-15'])
        ->and($rows->first()->user_agent)->toBe('TestBrowser/1.0')
        ->and($rows->first()->ip)->not->toBeNull()
        ->and(RecordConsent::documentVersion(ConsentType::Marketing))->toBe('2027-01-15');
});
