<?php

declare(strict_types=1);

use App\Actions\Account\DeleteAccount;
use App\Enums\AppointmentStatus;
use App\Enums\ConsentType;
use App\Events\AppointmentCancelled;
use App\Models\Appointment;
use App\Models\AuditLog;
use App\Models\Consent;
use App\Models\Customer;
use App\Models\Shop;
use App\Models\ShopMember;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;

function deletePayload(array $overrides = []): array
{
    return array_merge(['delete_password' => 'password', 'delete_confirmation' => 'ELIMINA'], $overrides);
}

/**
 * A customer with profiles in two shops: past, future and pending appointments, a favourite and a session.
 *
 * @return array<string, mixed>
 */
function deletionFixture(): array
{
    CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-03 10:00', 'UTC'));

    $user = User::factory()->create(['email' => 'giulia@example.com', 'phone' => '+393331234567']);
    Consent::factory()->for($user)->type(ConsentType::Privacy)->create(['ip' => '10.0.0.1']);
    [$shopA, $shopB] = Shop::factory()->published()->count(2)->create();

    $profileA = Customer::factory()->for($shopA)->forUser($user)->create([
        'email' => 'giulia@example.com', 'phone' => '+393331234567', 'notes' => 'Preferisce la mattina',
    ]);
    $profileA->forceFill(['no_show_count' => 2])->save();
    $profileB = Customer::factory()->for($shopB)->forUser($user)->create(['email' => 'giulia@example.com']);

    $past = Appointment::factory()->for($shopA)->forCustomer($profileA)->status(AppointmentStatus::Completed)
        ->at(CarbonImmutable::parse('2026-11-20 09:00', 'UTC'))->create(['customer_note' => 'nota passata']);
    // An active appointment that already started is left to the shop (completed / no-show).
    $started = Appointment::factory()->for($shopA)->forCustomer($profileA)
        ->at(CarbonImmutable::parse('2026-12-03 09:45', 'UTC'))->create();
    $futureA = Appointment::factory()->for($shopA)->forCustomer($profileA)
        ->at(CarbonImmutable::parse('2026-12-03 11:00', 'UTC'))->create(['customer_note' => 'nota futura']);
    $futureB = Appointment::factory()->for($shopB)->forCustomer($profileB)->pending()
        ->at(CarbonImmutable::parse('2026-12-10 15:00', 'UTC'))->create();
    $otherCustomer = Appointment::factory()->for($shopA)
        ->at(CarbonImmutable::parse('2026-12-05 15:00', 'UTC'))->create(['customer_note' => 'di un altro']);

    DB::table('favourites')->insert(['user_id' => $user->id, 'shop_id' => $shopA->id, 'created_at' => now()]);
    DB::table('sessions')->insert(['id' => 'sess-giulia', 'user_id' => $user->id, 'payload' => '', 'last_activity' => time()]);
    DB::table('sessions')->insert(['id' => 'sess-other', 'user_id' => null, 'payload' => '', 'last_activity' => time()]);
    DB::table('password_reset_tokens')->insert(['email' => 'giulia@example.com', 'token' => 'x', 'created_at' => now()]);

    return compact('user', 'shopA', 'shopB', 'profileA', 'profileB', 'past', 'started', 'futureA', 'futureB', 'otherCustomer');
}

afterEach(function (): void {
    CarbonImmutable::setTestNow();
});

it('anonymises the account and the shop records, keeping the shops\' history', function (): void {
    Event::fake([AppointmentCancelled::class]);
    $f = deletionFixture();
    $user = $f['user'];

    $this->actingAs($user)
        ->delete(route('account.destroy'), deletePayload())
        ->assertRedirect(route('home'))
        ->assertSessionHas('toast', ['type' => 'success', 'message' => __('account.delete.done')]);

    $this->assertGuest();

    $deleted = User::withTrashed()->findOrFail($user->id);
    expect($deleted->trashed())->toBeTrue()
        ->and([$deleted->first_name, $deleted->last_name])->toBe(['Utente', 'eliminato'])
        ->and($deleted->email)->toBe('deleted-'.$user->id.'@anonymised.invalid')
        ->and($deleted->phone)->toBeNull()
        ->and($deleted->remember_token)->toBeNull()
        ->and($deleted->notify_reminders)->toBeFalse()
        ->and($deleted->email_verified_at)->toBeNull()
        ->and(Hash::check('password', $deleted->password))->toBeFalse();

    foreach ([$f['profileA'], $f['profileB']] as $profile) {
        $profile = Customer::withoutGlobalScopes()->findOrFail($profile->id);
        expect($profile->user_id)->toBeNull()
            ->and($profile->full_name)->toBe('Cliente eliminato')
            ->and($profile->email)->toBeNull()
            ->and($profile->phone)->toBeNull()
            ->and($profile->notes)->toBeNull()
            ->and($profile->trashed())->toBeFalse();
    }
    expect(Customer::withoutGlobalScopes()->findOrFail($f['profileA']->id)->no_show_count)->toBe(2);

    // Past appointment kept as is (snapshot), note cleared.
    $past = Appointment::withoutGlobalScopes()->findOrFail($f['past']->id);
    expect($past->status)->toBe(AppointmentStatus::Completed)
        ->and($past->service_name)->toBe('Taglio uomo')
        ->and($past->customer_note)->toBeNull()
        ->and(Appointment::withoutGlobalScopes()->findOrFail($f['started']->id)->status)->toBe(AppointmentStatus::Confirmed)
        ->and(Appointment::withoutGlobalScopes()->findOrFail($f['otherCustomer']->id)->customer_note)->toBe('di un altro');

    // Future active appointments in both shops cancelled by the customer, with history and events.
    foreach (['futureA' => AppointmentStatus::Confirmed, 'futureB' => AppointmentStatus::Pending] as $key => $from) {
        $appointment = Appointment::withoutGlobalScopes()->findOrFail($f[$key]->id);
        expect($appointment->status)->toBe(AppointmentStatus::CancelledByCustomer)
            ->and($appointment->cancellation_reason)->toBe(__('account.delete.cancellation_reason'))
            ->and($appointment->customer_note)->toBeNull();

        $change = $appointment->statusChanges()->withoutGlobalScopes()->sole();
        expect($change->from_status)->toBe($from)
            ->and($change->to_status)->toBe(AppointmentStatus::CancelledByCustomer)
            ->and($change->changed_by_user_id)->toBe($user->id)
            ->and($change->shop_id)->toBe($appointment->shop_id);
    }
    Event::assertDispatchedTimes(AppointmentCancelled::class, 2);
    Event::assertDispatched(AppointmentCancelled::class, fn (AppointmentCancelled $e) => $e->appointment->id === $f['futureB']->id);

    expect(DB::table('favourites')->where('user_id', $user->id)->exists())->toBeFalse()
        ->and(DB::table('sessions')->pluck('id')->all())->toBe(['sess-other'])
        ->and(DB::table('password_reset_tokens')->where('email', 'giulia@example.com')->exists())->toBeFalse()
        // Consents are kept as legal proof.
        ->and(Consent::query()->where('user_id', $user->id)->count())->toBe(1);

    $audit = AuditLog::query()->where('action', 'account.deleted')->sole();
    expect($audit->actor_user_id)->toBe($user->id)
        ->and($audit->subject_id)->toBe($user->id)
        ->and($audit->changes)->toEqual(['customer_profiles' => 2, 'memberships' => 0, 'cancelled_appointments' => 2, 'ratings' => 0, 'feedback_reports' => 0])
        ->and(json_encode($audit->changes))->not->toContain('giulia');
});

it('frees the email: the same address can register again and the old account cannot log in', function (): void {
    $user = User::factory()->create(['email' => 'giulia@example.com']);
    $this->actingAs($user)->delete(route('account.destroy'), deletePayload())->assertRedirect(route('home'));

    $this->post(route('login.store'), ['email' => 'giulia@example.com', 'password' => 'password'])
        ->assertSessionHasErrors('email');
    $this->assertGuest();

    $this->post(route('register.store'), [
        'first_name' => 'Giulia', 'last_name' => 'Nuova', 'email' => 'giulia@example.com', 'phone' => '',
        'password' => 'segreta123', 'password_confirmation' => 'segreta123', 'accept_terms' => '1', 'accept_privacy' => '1',
    ])->assertSessionHasNoErrors();

    expect(User::query()->where('email', 'giulia@example.com')->sole()->id)->not->toBe($user->id);
});

it('refuses the deletion while the user is the last active owner of a shop', function (): void {
    $user = User::factory()->create();
    $shop = Shop::factory()->published()->create(['name' => 'Barberia Uno']);
    ShopMember::factory()->for($shop)->owner()->state(['user_id' => $user->id])->create();

    $this->actingAs($user)->from(route('account.privacy'))
        ->delete(route('account.destroy'), deletePayload())
        ->assertRedirect(route('account.privacy'))
        ->assertSessionHasErrors(['delete_account' => __('account.delete.last_owner', ['shops' => 'Barberia Uno'])]);

    $this->assertAuthenticatedAs($user);
    expect($user->fresh()->trashed())->toBeFalse()
        ->and(AuditLog::query()->where('action', 'account.deleted')->exists())->toBeFalse();

    $this->actingAs($user)->from(route('account.privacy'))->followingRedirects()
        ->delete(route('account.destroy'), deletePayload())
        ->assertOk()
        ->assertSee(__('account.delete.last_owner', ['shops' => 'Barberia Uno']));
});

it('deactivates and unlinks memberships when another owner remains', function (): void {
    $user = User::factory()->create();
    $shop = Shop::factory()->published()->create();
    $own = ShopMember::factory()->for($shop)->owner()->state(['user_id' => $user->id])->create();
    $other = ShopMember::factory()->for($shop)->owner()->create();
    $staffShop = Shop::factory()->published()->create();
    $staff = ShopMember::factory()->for($staffShop)->staff()->state(['user_id' => $user->id, 'display_name' => 'Giulia B.'])->create();
    // An inactive owner row in a shop with nobody else does not block the deletion.
    $inactive = ShopMember::factory()->owner()->inactive()->state(['user_id' => $user->id])->create();

    expect(app(DeleteAccount::class)->handle($user))->toBeTrue();

    foreach ([$own, $staff, $inactive] as $member) {
        $member = ShopMember::withoutGlobalScopes()->findOrFail($member->id);
        expect($member->user_id)->toBeNull()
            ->and($member->is_active)->toBeFalse();
    }
    expect(ShopMember::withoutGlobalScopes()->findOrFail($staff->id)->display_name)->toBe('Giulia B.')
        ->and(ShopMember::withoutGlobalScopes()->findOrFail($other->id)->is_active)->toBeTrue()
        ->and(AuditLog::query()->where('action', 'account.deleted')->sole()->changes['memberships'])->toBe(3);
});

it('lets the owner of a deleted (trashed) shop leave', function (): void {
    $user = User::factory()->create();
    $shop = Shop::factory()->create();
    ShopMember::factory()->for($shop)->owner()->state(['user_id' => $user->id])->create();
    $shop->delete();

    expect(app(DeleteAccount::class)->handle($user))->toBeTrue()
        ->and($user->trashed())->toBeTrue();
});

it('refuses a wrong password or a missing confirmation', function (array $payload, string $field): void {
    $user = User::factory()->create();

    $this->actingAs($user)->delete(route('account.destroy'), deletePayload($payload))
        ->assertSessionHasErrors($field);

    $this->assertAuthenticatedAs($user);
    expect($user->fresh()->trashed())->toBeFalse();
})->with([
    'wrong password' => [['delete_password' => 'sbagliata'], 'delete_password'],
    'no password' => [['delete_password' => ''], 'delete_password'],
    'no confirmation' => [['delete_confirmation' => ''], 'delete_confirmation'],
    'wrong word' => [['delete_confirmation' => 'cancella'], 'delete_confirmation'],
]);

it('accepts the confirmation word in any case', function (): void {
    $user = User::factory()->create();

    $this->actingAs($user)->delete(route('account.destroy'), deletePayload(['delete_confirmation' => ' elimina ']))
        ->assertRedirect(route('home'));

    expect($user->fresh()->trashed())->toBeTrue();
});

it('throttles deletion attempts', function (): void {
    $user = User::factory()->create();

    foreach (range(1, 5) as $i) {
        $this->actingAs($user)->delete(route('account.destroy'), deletePayload(['delete_password' => 'sbagliata']));
    }

    $this->actingAs($user)->delete(route('account.destroy'), deletePayload())
        ->assertSessionHasErrors(['delete_password' => __('account.delete.throttled', ['minutes' => 60])]);
    expect($user->fresh()->trashed())->toBeFalse();
});

it('is idempotent', function (): void {
    Event::fake([AppointmentCancelled::class]);
    $f = deletionFixture();
    $action = app(DeleteAccount::class);

    expect($action->handle($f['user']))->toBeTrue();
    $snapshot = User::withTrashed()->findOrFail($f['user']->id)->only(['email', 'first_name', 'deleted_at']);

    expect($action->handle($f['user']))->toBeFalse()
        ->and(User::withTrashed()->findOrFail($f['user']->id)->only(['email', 'first_name', 'deleted_at']))->toEqual($snapshot)
        ->and(AuditLog::query()->where('action', 'account.deleted')->count())->toBe(1);
    Event::assertDispatchedTimes(AppointmentCancelled::class, 2);
});

it('requires login', function (): void {
    $this->delete(route('account.destroy'), deletePayload())->assertRedirect(route('login'));
});

it('shows the anonymised customer as "Cliente eliminato" on the shop side', function (): void {
    $f = deletionFixture();
    $owner = ShopMember::factory()->for($f['shopA'])->owner()->create()->user;
    app(DeleteAccount::class)->handle($f['user']);
    $profile = Customer::withoutGlobalScopes()->findOrFail($f['profileA']->id);

    $this->actingAs($owner)->get(route('shop.customers.index', ['shop' => $f['shopA']]))
        ->assertOk()
        ->assertSee('Cliente eliminato')
        ->assertDontSee('giulia@example.com');

    $this->actingAs($owner)->get(route('shop.customers.show', ['shop' => $f['shopA'], 'customer' => $profile]))
        ->assertOk()
        ->assertSee('Cliente eliminato')
        ->assertSee('Taglio uomo')
        ->assertDontSee('giulia@example.com')
        ->assertDontSee('Preferisce la mattina');

    $this->actingAs($owner)->get(route('shop.dashboard', ['shop' => $f['shopA']]))->assertOk();
});
