<?php

declare(strict_types=1);

use App\Actions\Staff\InviteStaffMember;
use App\Enums\ShopRole;
use App\Enums\StaffPermission;
use App\Livewire\Shop\Staff\CreateStaffMember;
use App\Livewire\Shop\Staff\EditStaffMember;
use App\Models\Shop;
use App\Models\ShopMember;
use App\Models\User;
use App\Notifications\StaffInvitation;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

/**
 * Invites $email to $shop and returns [member, signed URL from the e-mail].
 *
 * @return array{0: ShopMember, 1: string}
 */
function inviteToShopForTest(Shop $shop, User $inviter, string $email = 'giulia@example.com'): array
{
    Notification::fake();

    $member = app(InviteStaffMember::class)->handle($shop, $inviter, ['email' => $email, 'display_name' => 'Giulia']);

    $url = null;
    Notification::assertSentOnDemand(StaffInvitation::class, function (StaffInvitation $n, array $channels, AnonymousNotifiable $notifiable) use (&$url, $email): bool {
        $url = $n->url;

        return $notifiable->routes['mail'] === strtolower($email);
    });

    return [$member, (string) $url];
}

beforeEach(function () {
    $this->shop = Shop::factory()->active()->create(['name' => 'Barberia Da Mario']);
    $this->ownerMember = ShopMember::factory()->for($this->shop)->owner()->create();
    $this->owner = $this->ownerMember->user;
});

it('creates a pending membership and e-mails a signed link', function () {
    [$member, $url] = inviteToShopForTest($this->shop, $this->owner, 'Giulia@Example.com');

    expect($member->user_id)->toBeNull()
        ->and($member->invited_email)->toBe('giulia@example.com')
        ->and($member->role)->toBe(ShopRole::Staff)
        ->and($member->is_active)->toBeFalse()
        ->and($member->permissions->all())->toBe(StaffPermission::defaults())
        ->and($member->invitation_token)->toHaveLength(64)
        ->and($url)->toContain('/invito/'.$member->id.'/')
        ->and($url)->toContain('signature=')
        ->and($url)->toContain('expires=');

    // Only the hash is stored: the plain token in the URL differs from the column.
    $plain = explode('?', basename(parse_url($url, PHP_URL_PATH) ?: ''))[0];
    expect($plain)->toHaveLength(64)
        ->and($member->invitation_token)->toBe(hash('sha256', $plain));
});

it('renders the invitation e-mail in Italian', function () {
    [$member] = inviteToShopForTest($this->shop, $this->owner);

    Notification::assertSentOnDemand(StaffInvitation::class, function (StaffInvitation $n): bool {
        $mail = $n->toMail(new AnonymousNotifiable);

        return $mail->subject === __('staff.invitation.mail.subject', ['shop' => 'Barberia Da Mario'])
            && str_contains(implode(' ', $mail->introLines), 'Barberia Da Mario')
            && $mail->actionUrl === $n->url;
    });

    expect(StaffInvitation::class)->toImplement(ShouldQueue::class);
});

it('invites from the create page and rejects people already in the staff', function () {
    Notification::fake();
    $existing = ShopMember::factory()->for($this->shop)->create();

    Livewire::actingAs($this->owner)
        ->test(CreateStaffMember::class, ['shop' => $this->shop])
        ->set('display_name', 'Collega')
        ->set('email', strtoupper($existing->user->email))
        ->call('save')
        ->assertHasErrors(['email']);

    Livewire::actingAs($this->owner)
        ->test(CreateStaffMember::class, ['shop' => $this->shop])
        ->set('display_name', 'Nuova')
        ->set('email', 'nuova@example.com')
        ->call('save')
        ->assertHasNoErrors();

    $member = $this->shop->members()->where('invited_email', 'nuova@example.com')->firstOrFail();

    Notification::assertSentOnDemandTimes(StaffInvitation::class, 1);

    // Same e-mail twice → already invited.
    expect(fn () => app(InviteStaffMember::class)->handle($this->shop, $this->owner, ['email' => 'nuova@example.com', 'display_name' => 'X']))
        ->toThrow(ValidationException::class);

    expect($member->is_active)->toBeFalse();
});

it('shows guests how to log in and brings them back after login', function () {
    [, $url] = inviteToShopForTest($this->shop, $this->owner);
    $user = User::factory()->create(['email' => 'giulia@example.com', 'password' => 'segreta123']);

    $this->get($url)
        ->assertOk()
        ->assertSee('Barberia Da Mario')
        ->assertSee(__('staff.invitation.login'))
        ->assertSee(__('staff.invitation.register'));

    expect(session('url.intended'))->toBe($url);

    $this->post(route('login.store'), ['email' => 'giulia@example.com', 'password' => 'segreta123'])
        ->assertRedirect($url);

    $this->get($url)->assertOk()->assertSee(__('staff.invitation.accept'));
});

it('accepts the invitation for the invited, verified user', function () {
    [$member, $url] = inviteToShopForTest($this->shop, $this->owner);
    $user = User::factory()->create(['email' => 'GIULIA@example.com']);

    $this->actingAs($user)->post($url)
        ->assertRedirect(route('shop.dashboard', ['shop' => $this->shop]));

    $member->refresh();
    expect($member->user_id)->toBe($user->id)
        ->and($member->is_active)->toBeTrue()
        ->and($member->invitation_token)->toBeNull()
        ->and($member->invitation_accepted_at)->not->toBeNull();

    $this->actingAs($user)->get(route('shop.dashboard', ['shop' => $this->shop]))->assertOk();

    // The link cannot be used twice.
    $this->actingAs($user)->get($url)->assertForbidden()->assertSee(__('staff.invitation.state.invalid'));
});

it('explains a wrong e-mail and does not accept', function () {
    [$member, $url] = inviteToShopForTest($this->shop, $this->owner);
    $other = User::factory()->create(['email' => 'altro@example.com']);

    $this->actingAs($other)->get($url)
        ->assertOk()
        ->assertSee(__('staff.invitation.switch_account'))
        ->assertDontSee(__('staff.invitation.accept'));

    $this->actingAs($other)->post($url)->assertRedirect($url);

    expect($member->refresh()->user_id)->toBeNull();
});

it('asks unverified users to verify first', function () {
    [$member, $url] = inviteToShopForTest($this->shop, $this->owner);
    $user = User::factory()->unverified()->create(['email' => 'giulia@example.com']);

    $this->actingAs($user)->get($url)->assertOk()->assertSee(__('staff.invitation.state.unverified'));
    $this->actingAs($user)->post($url);

    expect($member->refresh()->user_id)->toBeNull();
});

it('rejects expired links', function () {
    [$member, $url] = inviteToShopForTest($this->shop, $this->owner);
    $user = User::factory()->create(['email' => 'giulia@example.com']);

    $this->travel(StaffInvitation::VALID_DAYS + 1)->days();

    $this->actingAs($user)->get($url)->assertForbidden()->assertSee(__('staff.invitation.state.invalid'));
    $this->actingAs($user)->post($url)->assertForbidden();

    expect($member->refresh()->user_id)->toBeNull();
});

it('rejects tampered tokens and signatures', function (string $tamper) {
    [$member, $url] = inviteToShopForTest($this->shop, $this->owner);
    $user = User::factory()->create(['email' => 'giulia@example.com']);

    $bad = match ($tamper) {
        'token' => preg_replace('#/invito/(\d+)/[^?]+#', '/invito/$1/'.str_repeat('a', 64), $url),
        'signature' => preg_replace('/signature=[0-9a-f]+/', 'signature='.str_repeat('0', 64), $url),
        'member' => preg_replace('#/invito/\d+/#', '/invito/'.($member->id + 1000).'/', $url),
        'unsigned' => strtok($url, '?'),
    };

    $this->actingAs($user)->get((string) $bad)->assertForbidden();
    $this->actingAs($user)->post((string) $bad)->assertForbidden();

    expect($member->refresh()->user_id)->toBeNull();
})->with(['token', 'signature', 'member', 'unsigned']);

it('re-signing with a valid signature still needs the right token', function () {
    [$member] = inviteToShopForTest($this->shop, $this->owner);
    $user = User::factory()->create(['email' => 'giulia@example.com']);

    $forged = URL::temporarySignedRoute('invitations.show', now()->addDay(), ['member' => $member->id, 'token' => str_repeat('b', 64)]);

    $this->actingAs($user)->get($forged)->assertForbidden();
});

it('tells a user who is already a member of the shop', function () {
    $staff = ShopMember::factory()->for($this->shop)->create();
    // Invitation created before the person joined in another way (e.g. a second invite accepted).
    $member = ShopMember::factory()->for($this->shop)->withoutLogin()->inactive()->create(['invited_email' => $staff->user->email]);
    $token = str_repeat('c', 64);
    $member->forceFill(['invitation_token' => hash('sha256', $token)])->save();
    $url = URL::temporarySignedRoute('invitations.show', now()->addDay(), ['member' => $member->id, 'token' => $token]);

    $this->actingAs($staff->user)->get($url)->assertOk()->assertSee(__('staff.invitation.state.already_member', ['shop' => 'Barberia Da Mario']));
    $this->actingAs($staff->user)->post($url)->assertRedirect($url);

    expect($member->refresh()->user_id)->toBeNull();
});

it('throttles resending to once per minute and rotates the token', function () {
    [$member, $url] = inviteToShopForTest($this->shop, $this->owner);
    $firstHash = $member->invitation_token;

    $component = Livewire::actingAs($this->owner)->test(EditStaffMember::class, ['shop' => $this->shop, 'member' => $member]);

    // The invite itself started the cooldown.
    $component->call('resendInvitation')->assertHasErrors(['invitation']);

    $this->travel(61)->seconds();
    $component->call('resendInvitation')->assertHasNoErrors();

    expect($member->refresh()->invitation_token)->not->toBe($firstHash);
    Notification::assertSentOnDemandTimes(StaffInvitation::class, 2);

    $component->call('resendInvitation')->assertHasErrors(['invitation']);
    Notification::assertSentOnDemandTimes(StaffInvitation::class, 2);

    // The old link no longer works.
    $user = User::factory()->create(['email' => 'giulia@example.com']);
    $this->actingAs($user)->get($url)->assertForbidden();
});

it('revokes a pending invitation when it is cancelled', function () {
    [$member, $url] = inviteToShopForTest($this->shop, $this->owner);

    Livewire::actingAs($this->owner)
        ->test(EditStaffMember::class, ['shop' => $this->shop, 'member' => $member])
        ->call('remove')
        ->assertHasNoErrors();

    $user = User::factory()->create(['email' => 'giulia@example.com']);
    $this->actingAs($user)->get($url)->assertForbidden();
});
