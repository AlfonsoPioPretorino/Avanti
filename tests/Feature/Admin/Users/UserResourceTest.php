<?php

declare(strict_types=1);

use App\Actions\Admin\BlockUser;
use App\Actions\Admin\DeleteUser;
use App\Actions\Admin\ResendVerificationEmail;
use App\Enums\ConsentType;
use App\Filament\Resources\Users\Pages\ListUsers;
use App\Filament\Resources\Users\Pages\ViewUser;
use App\Models\AuditLog;
use App\Models\Consent;
use App\Models\Customer;
use App\Models\Shop;
use App\Models\ShopMember;
use App\Models\User;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

beforeEach(function () {
    $this->admin = User::factory()->superAdmin()->create(['email' => 'boss@avanti.test']);
    $this->actingAs($this->admin);
});

it('forbids the resource to guests, regular users and blocked admins', function () {
    $user = User::factory()->create();

    $this->actingAs(User::factory()->create())->get('/admin/users')->assertForbidden();
    $this->actingAs(User::factory()->create())->get("/admin/users/{$user->id}")->assertForbidden();
    $this->actingAs(User::factory()->superAdmin()->blocked()->create())->get('/admin/users')->assertForbidden();

    auth()->logout();
    $this->get('/admin/users')->assertRedirect('/admin/login');
});

it('lists users in Italian with their status', function () {
    User::factory()->create(['first_name' => 'Lucia', 'last_name' => 'Ferri', 'email' => 'lucia@esempio.test', 'created_at' => '2026-03-05 10:00:00']);
    User::factory()->blocked()->create(['email' => 'bloccato@esempio.test']);

    $this->get('/admin/users')
        ->assertOk()
        ->assertSee('Utenti')
        ->assertSee('Lucia Ferri')
        ->assertSee('lucia@esempio.test')
        ->assertSee('bloccato@esempio.test')
        ->assertSee('05/03/2026');
});

it('has no create, edit or bulk actions', function () {
    expect(Route::has('filament.admin.resources.users.index'))->toBeTrue()
        ->and(Route::has('filament.admin.resources.users.view'))->toBeTrue()
        ->and(Route::has('filament.admin.resources.users.create'))->toBeFalse()
        ->and(Route::has('filament.admin.resources.users.edit'))->toBeFalse();

    $list = Livewire::test(ListUsers::class)->assertActionDoesNotExist('create');

    expect($list->instance()->getTable()->getFlatBulkActions())->toBe([]);
});

it('searches by name, full name and email', function () {
    $a = User::factory()->create(['first_name' => 'Marta', 'last_name' => 'Conti', 'email' => 'mc@uno.test']);
    $b = User::factory()->create(['first_name' => 'Paolo', 'last_name' => 'Neri', 'email' => 'pn@due.test']);

    Livewire::test(ListUsers::class)->searchTable('Marta')->assertCanSeeTableRecords([$a])->assertCanNotSeeTableRecords([$b]);
    Livewire::test(ListUsers::class)->searchTable('Paolo Neri')->assertCanSeeTableRecords([$b])->assertCanNotSeeTableRecords([$a]);
    Livewire::test(ListUsers::class)->searchTable('due.test')->assertCanSeeTableRecords([$b])->assertCanNotSeeTableRecords([$a]);
});

it('filters super admins, blocked, unverified and deleted users', function () {
    $plain = User::factory()->create();
    $blocked = User::factory()->blocked()->create();
    $unverified = User::factory()->unverified()->create();
    $deleted = User::factory()->create();
    $deleted->delete();

    Livewire::test(ListUsers::class)
        ->assertCanSeeTableRecords([$plain, $blocked, $unverified, $this->admin])
        ->assertCanNotSeeTableRecords([$deleted]);

    Livewire::test(ListUsers::class)->filterTable('is_super_admin', true)
        ->assertCanSeeTableRecords([$this->admin])->assertCanNotSeeTableRecords([$plain, $blocked]);

    Livewire::test(ListUsers::class)->filterTable('blocked', true)
        ->assertCanSeeTableRecords([$blocked])->assertCanNotSeeTableRecords([$plain, $unverified]);

    Livewire::test(ListUsers::class)->filterTable('unverified', true)
        ->assertCanSeeTableRecords([$unverified])->assertCanNotSeeTableRecords([$plain, $blocked]);

    Livewire::test(ListUsers::class)->filterTable('trashed', false)
        ->assertCanSeeTableRecords([$deleted])->assertCanNotSeeTableRecords([$plain]);
});

it('shows profile, memberships, customer profiles, consents and recent audit entries', function () {
    $user = User::factory()->create(['first_name' => 'Elena', 'last_name' => 'Galli', 'email' => 'elena@esempio.test']);
    $shop = Shop::factory()->active()->create(['name' => 'Barberia del Porto']);
    ShopMember::factory()->for($shop)->owner()->for($user)->create();
    Customer::factory()->for(Shop::factory())->for($user)->create();
    Customer::factory()->for(Shop::factory())->for($user)->create();
    Consent::factory()->for($user)->create(['type' => ConsentType::Privacy, 'granted' => true, 'document_version' => '2026-01']);
    app(BlockUser::class)->handle($user, $this->admin, 'Spam');

    $this->get("/admin/users/{$user->id}")
        ->assertOk()
        ->assertSee('Elena')
        ->assertSee('elena@esempio.test')
        ->assertSee('Barberia del Porto')
        ->assertSee(__('enums.shop_role.owner'))
        ->assertSee(ConsentType::Privacy->label())
        ->assertSee('2026-01')
        ->assertSee(__('admin.audit.actions')['user.blocked'])
        ->assertSee('boss@avanti.test');

    expect(Livewire::test(ViewUser::class, ['record' => $user->id])->instance()->getRecord()->customer_profiles_count)->toBe(2);
});

it('blocks a user with a reason, audits it and logs the user out on the next request', function () {
    $user = User::factory()->create();

    Livewire::test(ViewUser::class, ['record' => $user->id])
        ->assertActionHidden('unblock')
        ->callAction('block', ['reason' => 'Abuso delle prenotazioni'])
        ->assertHasNoActionErrors()
        ->assertNotified(__('admin.users.block.done'));

    $log = AuditLog::query()->where('action', 'user.blocked')->sole();

    expect($user->refresh()->isBlocked())->toBeTrue()
        ->and($log->actor_user_id)->toBe($this->admin->id)
        ->and($log->subject_id)->toBe($user->id)
        ->and($log->changes)->toBe(['reason' => 'Abuso delle prenotazioni']);

    $this->actingAs($user)->get('/account/profilo')->assertRedirect(route('login'));
    $this->assertGuest();
});

it('unblocks a user and audits it', function () {
    $user = User::factory()->blocked()->create();

    Livewire::test(ViewUser::class, ['record' => $user->id])
        ->assertActionHidden('block')
        ->callAction('unblock')
        ->assertNotified(__('admin.users.unblock.done'));

    expect($user->refresh()->isBlocked())->toBeFalse()
        ->and(AuditLog::query()->where('action', 'user.unblocked')->sole()->subject_id)->toBe($user->id);
});

it('cannot block or delete yourself', function () {
    Livewire::test(ViewUser::class, ['record' => $this->admin->id])
        ->assertActionHidden('block')
        ->assertActionHidden('gdprDelete');

    expect(fn () => app(BlockUser::class)->handle($this->admin, $this->admin))->toThrow(ValidationException::class, __('admin.users.block.self'))
        ->and(fn () => app(DeleteUser::class)->handle($this->admin, $this->admin))->toThrow(ValidationException::class, __('admin.users.delete.self'));

    expect($this->admin->refresh()->isBlocked())->toBeFalse()
        ->and($this->admin->trashed())->toBeFalse()
        ->and(AuditLog::query()->count())->toBe(0);
});

it('refuses to block or delete the last active super admin', function () {
    // Acting from the console (no actor): the target is the only non-blocked Super Admin left.
    $this->admin->forceFill(['blocked_at' => now()])->save();
    $last = User::factory()->superAdmin()->create();

    expect(fn () => app(BlockUser::class)->handle($last, null))->toThrow(ValidationException::class, __('admin.users.block.last_super_admin'))
        ->and(fn () => app(DeleteUser::class)->handle($last, null))->toThrow(ValidationException::class, __('admin.users.delete.last_super_admin'));

    expect($last->refresh()->isBlocked())->toBeFalse()
        ->and($last->trashed())->toBeFalse();
});

it('lets a super admin block another super admin', function () {
    $other = User::factory()->superAdmin()->create();

    Livewire::test(ViewUser::class, ['record' => $other->id])->callAction('block', ['reason' => null]);

    expect($other->refresh()->isBlocked())->toBeTrue()
        ->and(AuditLog::query()->where('action', 'user.blocked')->sole()->changes)->toBeNull();
    $this->actingAs($other)->get('/admin')->assertForbidden();
});

it('resends the verification email to unverified users only, throttled and audited', function () {
    Notification::fake();
    $user = User::factory()->unverified()->create();
    RateLimiter::clear(ResendVerificationEmail::throttleKey($user));

    Livewire::test(ViewUser::class, ['record' => $user->id])
        ->callAction('resendVerification')
        ->assertNotified(__('admin.users.resend_verification.done'));

    Notification::assertSentToTimes($user, VerifyEmail::class, 1);
    expect(AuditLog::query()->where('action', 'user.verification_resent')->sole()->subject_id)->toBe($user->id);

    // Second attempt within the decay window: refused, nothing sent.
    Livewire::test(ViewUser::class, ['record' => $user->id])
        ->callAction('resendVerification')
        ->assertNotified(__('admin.users.resend_verification.throttled', ['minutes' => 10]));

    Notification::assertSentToTimes($user, VerifyEmail::class, 1);
    expect(AuditLog::query()->where('action', 'user.verification_resent')->count())->toBe(1);

    $verified = User::factory()->create();
    Livewire::test(ViewUser::class, ['record' => $verified->id])->assertActionHidden('resendVerification');
    expect(fn () => app(ResendVerificationEmail::class)->handle($verified))->toThrow(ValidationException::class);
});

it('deletes a user (GDPR) after the typed confirmation and audits it with ids only', function () {
    $user = User::factory()->create(['first_name' => 'Sara', 'email' => 'sara@esempio.test']);
    $customer = Customer::factory()->for(Shop::factory())->for($user)->create();

    Livewire::test(ViewUser::class, ['record' => $user->id])
        ->callAction('gdprDelete', ['confirmation' => 'elimina?'])
        ->assertHasActionErrors(['confirmation']);

    expect($user->refresh()->trashed())->toBeFalse();

    Livewire::test(ViewUser::class, ['record' => $user->id])
        ->callAction('gdprDelete', ['confirmation' => 'ELIMINA'])
        ->assertHasNoActionErrors()
        ->assertNotified(__('admin.users.delete.done'));

    $user = User::withTrashed()->findOrFail($user->id);
    $log = AuditLog::query()->where('action', 'user.deleted')->sole();
    $accountLog = AuditLog::query()->where('action', 'account.deleted')->sole();

    expect($user->trashed())->toBeTrue()
        ->and($user->email)->toBe("deleted-{$user->id}@anonymised.invalid")
        ->and($customer->refresh()->user_id)->toBeNull()
        ->and($log->actor_user_id)->toBe($this->admin->id)
        ->and($log->subject_id)->toBe($user->id)
        ->and($log->changes)->toBeNull()
        ->and($accountLog->actor_user_id)->toBe($this->admin->id)
        ->and(json_encode([$log->changes, $accountLog->changes]))->not->toContain('sara');

    // The anonymised account stays viewable, without actions.
    $this->get("/admin/users/{$user->id}")->assertOk()->assertSee(__('admin.users.fields.deleted_at'));
    Livewire::test(ViewUser::class, ['record' => $user->id])
        ->assertActionHidden('gdprDelete')
        ->assertActionHidden('block');
});

it('shows the refusal for the last owner of a shop and deletes nothing', function () {
    $user = User::factory()->create();
    $shop = Shop::factory()->active()->create(['name' => 'Studio Aurora']);
    ShopMember::factory()->for($shop)->owner()->for($user)->create();

    Livewire::test(ViewUser::class, ['record' => $user->id])
        ->callAction('gdprDelete', ['confirmation' => 'ELIMINA'])
        ->assertNotified(__('admin.users.delete.refused'));

    expect($user->refresh()->trashed())->toBeFalse()
        ->and(AuditLog::query()->whereIn('action', ['user.deleted', 'account.deleted'])->count())->toBe(0);

    try {
        app(DeleteUser::class)->handle($user, $this->admin);
        $this->fail('Expected a refusal');
    } catch (ValidationException $e) {
        expect(collect($e->errors())->flatten()->first())->toContain('Studio Aurora');
    }
});
