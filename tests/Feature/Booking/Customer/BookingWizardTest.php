<?php

declare(strict_types=1);

use App\Domain\Booking\Availability;
use App\Domain\CustomerBooking\PendingBooking;
use App\Domain\CustomerBooking\SlotOption;
use App\Enums\AppointmentStatus;
use App\Livewire\Booking\BookingWizard;
use App\Models\Appointment;
use App\Models\AppointmentStatusChange;
use App\Models\Category;
use App\Models\Customer;
use App\Models\OpeningHour;
use App\Models\Service;
use App\Models\Shop;
use App\Models\ShopMember;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\Support\BookingWorld;

beforeEach(function () {
    $this->world = BookingWorld::create();
    $this->world->shop->forceFill(['is_published' => true])->save();
    $this->shop = $this->world->shop;
    $this->service = $this->world->service;
    $this->user = $this->world->user;
    // 10:00 local on the target day (Monday 2027-01-11, CET).
    $this->slotKey = SlotOption::keyFor(BookingWorld::at('10:00'));
});

afterEach(fn () => CarbonImmutable::setTestNow());

/** Wizard on the review step for $slotKey (anyone unless $member). */
function wizardAtReview(object $test, ?ShopMember $member = null, ?User $user = null): Testable
{
    $component = ($user ? Livewire::actingAs($user)->test(BookingWizard::class, ['shop' => $test->shop]) : Livewire::test(BookingWizard::class, ['shop' => $test->shop]))
        ->call('chooseService', $test->service->id)
        ->call('chooseMember', $member?->id ?? 'anyone')
        ->call('selectDay', BookingWorld::DAY)
        ->call('chooseSlot', $test->slotKey);

    return $component->assertSet('step', 'review');
}

/** Books Anna at 10:00 (another customer) as soon as the booking action takes its first row lock. */
function takeSlotOnFirstLock(object $test): void
{
    $done = false;
    DB::listen(function ($query) use (&$done, $test) {
        if ($done || ! str_contains(strtolower($query->sql), 'for update')) {
            return;
        }
        $done = true;
        Appointment::factory()->forService($test->service)->forMember($test->world->anna)->at(BookingWorld::at('10:00'))->create();
    });
}

describe('access', function () {
    it('is public for published shops', function () {
        $this->get(route('booking.create', $this->shop))
            ->assertOk()
            ->assertSee(__('booking_flow.service.title'))
            ->assertSee('Taglio');
    });

    it('is 404 for shops that are not publicly visible', function (array $attributes) {
        $this->shop->forceFill($attributes)->save();

        $this->get(route('booking.create', $this->shop))->assertNotFound();
    })->with([
        'unpublished' => [['is_published' => false]],
        'suspended' => [['status' => 'suspended']],
        'draft' => [['status' => 'draft']],
    ]);

    it('is 404 for a soft-deleted shop', function () {
        $slug = $this->shop->slug;
        $this->shop->delete();

        $this->get('/prenota/'.$slug)->assertNotFound();
    });
});

describe('service step', function () {
    it('lists only active services, grouped by category', function () {
        Service::factory()->for($this->shop)->create(['name' => 'Servizio spento', 'is_active' => false]);
        $deleted = Service::factory()->for($this->shop)->create(['name' => 'Servizio cancellato']);
        $deleted->delete();
        Service::factory()->for(Shop::factory()->published()->create())->create(['name' => 'Altro negozio']);

        Livewire::test(BookingWizard::class, ['shop' => $this->shop])
            ->assertSee(['Taglio', '€ 25,00', '30 min'])
            ->assertDontSee(['Servizio spento', 'Servizio cancellato', 'Altro negozio']);
    });

    it('preselects the service from ?servizio=', function () {
        Livewire::withQueryParams(['servizio' => (string) $this->service->id])
            ->test(BookingWizard::class, ['shop' => $this->shop])
            ->assertSet('step', 'staff')
            ->assertSet('serviceId', $this->service->id)
            ->assertSee(['Anna', 'Bruno', __('booking_flow.staff.anyone')]);
    });

    it('ignores a preselected service that is inactive or of another shop', function (mixed $id) {
        Livewire::withQueryParams(['servizio' => (string) $id])
            ->test(BookingWizard::class, ['shop' => $this->shop])
            ->assertSet('step', 'service')
            ->assertSet('serviceId', null);
    })->with([
        'inactive' => fn () => Service::factory()->for($this->shop)->create(['is_active' => false])->id,
        'other shop' => fn () => Service::factory()->for(Shop::factory()->published()->create())->create()->id,
        'garbage' => fn () => '1 OR 1=1',
    ]);

    it('rejects inactive and other shops services', function (mixed $id) {
        Livewire::test(BookingWizard::class, ['shop' => $this->shop])
            ->call('chooseService', $id)
            ->assertSet('step', 'service')
            ->assertSet('serviceId', null)
            ->assertSee(__('booking_flow.errors.service_unavailable'));
    })->with([
        'inactive' => fn () => Service::factory()->for($this->shop)->create(['is_active' => false])->id,
        'other shop' => fn () => Service::factory()->for(Shop::factory()->published()->create())->create()->id,
    ]);
});

describe('staff step', function () {
    it('offers "anyone" and only active, bookable, assigned members', function () {
        $inactive = ShopMember::factory()->for($this->shop)->staff()->create(['display_name' => 'Inattivo', 'is_active' => false]);
        $notBookable = ShopMember::factory()->for($this->shop)->staff()->create(['display_name' => 'Nonprenotabile', 'is_bookable' => false]);
        ShopMember::factory()->for($this->shop)->staff()->create(['display_name' => 'Nonassegnato']);
        $this->world->assign($inactive);
        $this->world->assign($notBookable);

        Livewire::test(BookingWizard::class, ['shop' => $this->shop])
            ->call('chooseService', $this->service->id)
            ->assertSet('step', 'staff')
            ->assertSee([__('booking_flow.staff.anyone'), 'Anna', 'Bruno'])
            ->assertDontSee(['Inattivo', 'Nonprenotabile', 'Nonassegnato']);
    });

    it('rejects members that are not eligible or belong to another shop', function (mixed $member) {
        Livewire::test(BookingWizard::class, ['shop' => $this->shop])
            ->call('chooseService', $this->service->id)
            ->call('chooseMember', $member)
            ->assertSet('step', 'staff')
            ->assertSet('memberId', null)
            ->assertSee(__('booking_flow.errors.member_unavailable'));
    })->with([
        'inactive' => fn () => (function () {
            $m = ShopMember::factory()->for($this->shop)->staff()->create(['is_active' => false]);
            $this->world->assign($m);

            return $m->id;
        })(),
        'not assigned' => fn () => ShopMember::factory()->for($this->shop)->staff()->create()->id,
        'other shop' => fn () => ShopMember::factory()->for(Shop::factory()->published()->create())->staff()->create()->id,
        'garbage' => fn () => 'abc',
    ]);

    it('locks the wizard state against client tampering', function (string $property, mixed $value) {
        Livewire::test(BookingWizard::class, ['shop' => $this->shop])
            ->set($property, $value);
    })->with([
        ['serviceId', 1],
        ['memberId', 1],
        ['slotKey', '2027-01-11T09:00:00Z'],
        ['step', 'review'],
        ['date', '2027-01-11'],
    ])->throws(CannotUpdateLockedPropertyException::class);
});

describe('slot step', function () {
    it('shows exactly the engine slots for the chosen day (anyone and a member)', function (?string $who) {
        $member = $who === null ? null : $this->world->{$who};
        // Anna is busy 11:00–12:00: "anyone" still has 11:00 thanks to Bruno.
        Appointment::factory()->forService($this->service)->forMember($this->world->anna)->at(BookingWorld::at('11:00'), 60)->create();

        $expected = array_map(
            fn ($slot) => SlotOption::keyFor($slot->startsAt),
            app(Availability::class)->slotsForDay($this->shop, $this->service, $member, BookingWorld::DAY),
        );

        $component = Livewire::test(BookingWizard::class, ['shop' => $this->shop])
            ->call('chooseService', $this->service->id)
            ->call('chooseMember', $member?->id ?? 'anyone')
            ->call('selectDay', BookingWorld::DAY);

        $html = $component->html();
        preg_match_all('/chooseSlot\(&#039;([^&]+)&#039;\)|chooseSlot\(\'([^\']+)\'\)/', $html, $m);
        $shown = array_values(array_filter(array_merge($m[1], $m[2])));

        expect($expected)->not->toBeEmpty()
            ->and($shown)->toBe($expected)
            ->and(in_array(SlotOption::keyFor(BookingWorld::at('11:00')), $shown, true))->toBe($who === null);
    })->with(['anyone' => null, 'anna' => 'anna']);

    it('starts on the first available day and respects the lead time today', function () {
        // Now = Monday 2027-01-04 09:00 local; lead 60 min → first slot today at 10:00.
        Livewire::test(BookingWizard::class, ['shop' => $this->shop])
            ->call('chooseService', $this->service->id)
            ->call('chooseMember', 'anyone')
            ->assertSet('date', '2027-01-04')
            ->assertSeeHtml('chooseSlot(\''.SlotOption::keyFor(BookingWorld::at('2027-01-04 10:00')).'\')')
            ->assertDontSeeHtml('chooseSlot(\''.SlotOption::keyFor(BookingWorld::at('2027-01-04 09:45')).'\')');
    });

    it('refuses days outside today … horizon and pages up to the horizon only', function () {
        $component = Livewire::test(BookingWizard::class, ['shop' => $this->shop])
            ->call('chooseService', $this->service->id)
            ->call('chooseMember', 'anyone');

        $component->call('selectDay', '2027-01-03')->assertSet('date', '2027-01-04')
            ->call('selectDay', '2027-03-06')->assertSet('date', '2027-01-04') // today + 61 days
            ->call('selectDay', '2027-03-05')->assertSet('date', '2027-03-05')->assertSet('page', 4)
            ->call('selectDay', 'not-a-date')->assertSet('date', '2027-03-05');

        foreach (range(1, 10) as $i) {
            $component->call('nextDays');
        }
        $component->assertSet('page', 4)->call('previousDays')->assertSet('page', 3);
    });

    it('refuses forged or unavailable slot keys', function (mixed $key) {
        Livewire::test(BookingWizard::class, ['shop' => $this->shop])
            ->call('chooseService', $this->service->id)
            ->call('chooseMember', 'anyone')
            ->call('chooseSlot', $key)
            ->assertSet('step', 'slot')
            ->assertSet('slotKey', null)
            ->assertSee(__('booking_flow.errors.slot_taken'));
    })->with([
        'before opening' => fn () => SlotOption::keyFor(BookingWorld::at('08:00')),
        'off grid' => fn () => SlotOption::keyFor(BookingWorld::at('10:07')),
        'beyond horizon' => fn () => SlotOption::keyFor(BookingWorld::at('2027-03-08 10:00')),
        'sunday (closed)' => fn () => SlotOption::keyFor(BookingWorld::at('2027-01-10 10:00')),
        'malformed' => fn () => '2027-01-11 09:00',
        'array' => fn () => ['x'],
    ]);

    it('labels both repeated 02:xx slots on the fall-back night', function () {
        CarbonImmutable::setTestNow('2027-10-25 10:00:00');
        $shop = Shop::factory()->published()->create(['timezone' => 'Europe/Rome', 'booking_settings' => ['min_lead_time_minutes' => 0, 'slot_interval_minutes' => 30]]);
        OpeningHour::factory()->for($shop)->on(7, '01:00:00', '04:00:00')->create();
        $service = Service::factory()->for($shop)->create(['duration_minutes' => 30, 'buffer_before_minutes' => 0, 'buffer_after_minutes' => 0]);
        $member = ShopMember::factory()->for($shop)->staff()->create();
        $service->staff()->attach($member->id, ['shop_id' => $shop->id]);

        $component = Livewire::test(BookingWizard::class, ['shop' => $shop])
            ->call('chooseService', $service->id)
            ->call('chooseMember', 'anyone')
            ->call('selectDay', '2027-10-31');

        // 01:00, 01:30, 02:00 (CEST), 02:30 (CEST), 02:00 (CET), 02:30 (CET), 03:00, 03:30 → 8 distinct UTC slots.
        $component->assertSeeInOrder(['01:00', '01:30', '02:00 (ora legale)', '02:30 (ora legale)', '02:00 (ora solare)', '02:30 (ora solare)', '03:00', '03:30']);
        expect(substr_count($component->html(), 'chooseSlot('))->toBe(8);
    });
});

describe('review step', function () {
    it('summarises the booking with the cancellation policy', function () {
        wizardAtReview($this, $this->world->bruno)
            ->assertSee(['Taglio', 'Bruno', 'lunedì 11 gennaio 2027', 'alle 10:00', '30 min', '€ 25,00'])
            ->assertSee(trans_choice('booking_flow.review.policy', 24, ['hours' => 24]))
            ->assertSee(__('booking_flow.review.guest_hint'));
    });

    it('shows "Chiunque" for anyone', function () {
        wizardAtReview($this)->assertSee(__('booking_flow.staff.anyone'));
    });

    it('shows the health warning only for health categories', function (bool $health) {
        $this->shop->forceFill(['category_id' => Category::factory()->create(['is_health' => $health])->id])->save();

        $component = wizardAtReview($this);
        $health
            ? $component->assertSee(__('booking_flow.review.health_warning'))
            : $component->assertDontSee(__('booking_flow.review.health_warning'));
    })->with(['health' => true, 'other' => false]);

    it('limits the note to 500 characters', function () {
        wizardAtReview($this, user: $this->user)
            ->set('note', str_repeat('a', 501))
            ->call('confirm')
            ->assertHasErrors(['note' => 'max']);

        expect(Appointment::query()->count())->toBe(0);
    });

    it('goes back but never forward without a choice', function () {
        wizardAtReview($this)
            ->call('goTo', 'staff')->assertSet('step', 'staff')
            ->call('goTo', 'review')->assertSet('step', 'staff')
            ->call('goTo', 'bogus')->assertSet('step', 'staff');
    });

    it('offers a back button on every step after the first, and syncs the steps with the browser history', function () {
        $component = wizardAtReview($this)
            ->assertSee('data-test="wizard-back"', false)
            ->assertSee('history.pushState', false)
            ->call('goTo', 'slot')->assertSet('step', 'slot')
            ->assertSee(__('booking_flow.nav.back_to_staff'))
            ->call('goTo', 'staff')->assertSet('step', 'staff')
            ->assertSee(__('booking_flow.nav.back_to_service'))
            ->assertDispatched('booking-step-changed', step: 'staff');

        $component->call('goTo', 'service')->assertSet('step', 'service')->assertDontSee('data-test="wizard-back"', false);
    });
});

describe('confirmation', function () {
    it('books for a verified user, creating the customer profile once', function (bool $autoConfirm, AppointmentStatus $status) {
        $this->shop->forceFill(['booking_settings' => $this->shop->booking_settings->with(['auto_confirm' => $autoConfirm])])->save();
        $user = User::factory()->create(['email_verified_at' => now()]);

        wizardAtReview($this, $this->world->anna, $user)
            ->set('note', '  Arrivo in bici  ')
            ->call('confirm')
            ->assertHasNoErrors();

        $appointment = Appointment::query()->sole();
        expect($appointment->status)->toBe($status)
            ->and($appointment->starts_at->equalTo(BookingWorld::at('10:00')))->toBeTrue()
            ->and($appointment->shop_member_id)->toBe($this->world->anna->id)
            ->and($appointment->source->value)->toBe('online')
            ->and($appointment->customer_note)->toBe('Arrivo in bici')
            ->and($appointment->created_by_user_id)->toBe($user->id)
            ->and(AppointmentStatusChange::query()->where('appointment_id', $appointment->id)->count())->toBe(1);

        // Second booking: same profile.
        $this->slotKey = SlotOption::keyFor(BookingWorld::at('15:00'));
        wizardAtReview($this, null, $user)->call('confirm')->assertHasNoErrors();

        expect(Customer::query()->withoutGlobalScopes()->where('user_id', $user->id)->count())->toBe(1)
            ->and(Appointment::query()->count())->toBe(2);
    })->with([
        'auto confirm' => [true, AppointmentStatus::Confirmed],
        'manual approval' => [false, AppointmentStatus::Pending],
    ]);

    it('redirects to the result page, which shows status and links', function () {
        $component = wizardAtReview($this, null, $this->user)->call('confirm');
        $appointment = Appointment::query()->sole();

        $component->assertRedirect(route('booking.confirmed', ['shop' => $this->shop, 'appointment' => $appointment]));

        $this->actingAs($this->user)->get(route('booking.confirmed', ['shop' => $this->shop, 'appointment' => $appointment]))
            ->assertOk()
            ->assertSee([__('booking_flow.done.confirmed_heading'), 'Ti aspettiamo lunedì 11/01 alle 10:00.'])
            ->assertSee(route('account.appointments.ics', $appointment), false)
            ->assertSee(route('account.appointments.index'), false);
    });

    it('shows "in attesa di conferma" on the result page for pending bookings', function () {
        $this->shop->forceFill(['booking_settings' => $this->shop->booking_settings->with(['auto_confirm' => false])])->save();
        wizardAtReview($this, null, $this->user)->call('confirm');
        $appointment = Appointment::query()->sole();

        $this->actingAs($this->user)->get(route('booking.confirmed', ['shop' => $this->shop, 'appointment' => $appointment]))
            ->assertOk()
            ->assertSee([__('booking_flow.done.pending_heading'), 'in attesa di conferma']);
    });

    it('hides the result page from other users and other shops', function () {
        wizardAtReview($this, null, $this->user)->call('confirm');
        $appointment = Appointment::query()->sole();

        $this->actingAs(User::factory()->create())
            ->get(route('booking.confirmed', ['shop' => $this->shop, 'appointment' => $appointment]))->assertNotFound();
        $this->actingAs($this->user)
            ->get(route('booking.confirmed', ['shop' => Shop::factory()->published()->create(), 'appointment' => $appointment]))->assertNotFound();
    });

    it('ignores a second submit', function () {
        $component = wizardAtReview($this, null, $this->user)->call('confirm')->assertSet('submitted', true);
        $component->call('confirm');

        expect(Appointment::query()->count())->toBe(1);
    });

    it('sends the customer back to the slots when the time was taken meanwhile', function () {
        $component = wizardAtReview($this, null, $this->user);

        foreach ([$this->world->anna, $this->world->bruno] as $member) {
            Appointment::factory()->forService($this->service)->forMember($member)->at(BookingWorld::at('10:00'))->create();
        }

        $component->call('confirm')
            ->assertSet('step', 'slot')
            ->assertSet('slotKey', null)
            ->assertSet('date', BookingWorld::DAY)
            ->assertSee(__('booking_flow.errors.slot_taken'))
            ->assertDontSeeHtml('chooseSlot(\''.$this->slotKey.'\')');

        expect(Appointment::query()->count())->toBe(2);
    });

    it('maps a slot lost inside the booking action to the same friendly message', function () {
        // Race: the slot is still free for the read-only engine, then someone books it right before our lock.
        $component = wizardAtReview($this, $this->world->anna, $this->user);
        takeSlotOnFirstLock($this);

        $component->call('confirm')
            ->assertSet('step', 'slot')
            ->assertSee(__('booking_flow.errors.slot_taken'));

        // (the competing insert lives in the action's transaction, rolled back with it)
        expect(Appointment::query()->where('customer_id', $this->world->customer->id)->exists())->toBeFalse()
            ->and(Customer::query()->withoutGlobalScopes()->where('user_id', $this->user->id)->exists())->toBeTrue(); // pre-existing profile kept
    });

    it('does not keep a new customer profile when the booking fails', function () {
        $user = User::factory()->create(['email_verified_at' => now()]);
        $component = wizardAtReview($this, $this->world->anna, $user);
        takeSlotOnFirstLock($this);

        $component->call('confirm')->assertSee(__('booking_flow.errors.slot_taken'));

        expect(Customer::query()->withoutGlobalScopes()->withTrashed()->where('user_id', $user->id)->exists())->toBeFalse();
    });

    it('explains the future-bookings limit', function () {
        $this->shop->forceFill(['booking_settings' => $this->shop->booking_settings->with(['max_future_bookings_per_customer' => 1])])->save();
        Appointment::factory()->forService($this->service)->forMember($this->world->bruno)->forCustomer($this->world->customer)->at(BookingWorld::at('2027-01-12 10:00'))->create();

        wizardAtReview($this, null, $this->user)
            ->call('confirm')
            ->assertHasErrors('confirm')
            ->assertSee(__('booking.errors.too_many_future_bookings'));

        expect(Appointment::query()->count())->toBe(1);
    });

    it('rate-limits booking attempts per user', function () {
        RateLimiter::increment('customer-booking:'.$this->user->id, amount: 10);

        wizardAtReview($this, null, $this->user)
            ->call('confirm')
            ->assertSee(__('booking_flow.errors.too_many_attempts'));

        expect(Appointment::query()->count())->toBe(0);
    });

    it('bounces back when the chosen member stops being bookable', function () {
        $component = wizardAtReview($this, $this->world->anna, $this->user);
        $this->world->anna->forceFill(['is_bookable' => false])->save();

        $component->call('confirm')
            ->assertSet('step', 'staff')
            ->assertSet('memberId', null)
            ->assertSee(__('booking_flow.errors.member_unavailable'));

        expect(Appointment::query()->count())->toBe(0);
    });

    it('restarts when the service is switched off meanwhile', function () {
        $component = wizardAtReview($this, null, $this->user);
        $this->service->forceFill(['is_active' => false])->save();

        $component->call('confirm')->assertSet('step', 'service')->assertSee(__('booking_flow.errors.service_unavailable'));
        expect(Appointment::query()->count())->toBe(0);
    });
});

describe('login / registration / verification', function () {
    it('keeps the selection through login and restores the review step', function () {
        $user = User::factory()->create(['email' => 'giulia@example.test', 'email_verified_at' => now()]);

        wizardAtReview($this, $this->world->bruno)
            ->set('note', 'Ciao!')
            ->call('confirm')
            ->assertRedirect(route('login'));

        expect(session(PendingBooking::SESSION_KEY))->toMatchArray([
            'shop_id' => $this->shop->id,
            'service_id' => $this->service->id,
            'member_id' => $this->world->bruno->id,
            'slot' => $this->slotKey,
            'note' => 'Ciao!',
        ])->and(Appointment::query()->count())->toBe(0);

        $this->get(route('login'))->assertSee('Accedi o registrati per confermare la prenotazione di lunedì 11/01 alle 10:00');

        $this->post(route('login.store'), ['email' => 'giulia@example.test', 'password' => 'password'])
            ->assertRedirect(route('booking.create', $this->shop));

        Livewire::actingAs($user)->test(BookingWizard::class, ['shop' => $this->shop])
            ->assertSet('step', 'review')
            ->assertSet('serviceId', $this->service->id)
            ->assertSet('memberId', $this->world->bruno->id)
            ->assertSet('slotKey', $this->slotKey)
            ->assertSet('note', 'Ciao!')
            ->assertSee(__('booking_flow.restored'))
            ->call('confirm')
            ->assertHasNoErrors();

        expect(Appointment::query()->sole()->shop_member_id)->toBe($this->world->bruno->id)
            ->and(session()->has(PendingBooking::SESSION_KEY))->toBeFalse();
    });

    it('keeps the selection through registration and email verification', function () {
        Notification::fake();

        wizardAtReview($this)->call('confirm')->assertRedirect(route('login'));

        $this->post(route('register.store'), [
            'first_name' => 'Mario', 'last_name' => 'Rossi', 'email' => 'mario@example.test', 'phone' => '333 123 4567',
            'password' => 'segreta123', 'password_confirmation' => 'segreta123', 'accept_terms' => '1', 'accept_privacy' => '1',
        ])->assertRedirect(route('booking.create', $this->shop)); // Fortify honours the intended URL

        $user = User::query()->where('email', 'mario@example.test')->sole();

        // Unverified: the wizard restores the review step, confirming sends to the verification notice.
        Livewire::actingAs($user)->test(BookingWizard::class, ['shop' => $this->shop])
            ->assertSet('step', 'review')
            ->call('confirm')
            ->assertRedirect(route('verification.notice'));
        expect(Appointment::query()->count())->toBe(0);

        $url = URL::temporarySignedRoute('verification.verify', now()->addMinutes(60), ['id' => $user->id, 'hash' => sha1($user->email)]);
        $this->actingAs($user)->get($url)->assertRedirect(route('booking.create', $this->shop));

        Livewire::actingAs($user->fresh())->test(BookingWizard::class, ['shop' => $this->shop])
            ->assertSet('step', 'review')
            ->assertSet('slotKey', $this->slotKey)
            ->call('confirm');

        $appointment = Appointment::query()->sole();
        expect($appointment->customer->user_id)->toBe($user->id);
    });

    it('sends an unverified user to the verification notice, keeping the selection', function () {
        $user = User::factory()->unverified()->create();

        wizardAtReview($this, null, $user)
            ->call('confirm')
            ->assertRedirect(route('verification.notice'));

        expect(session(PendingBooking::SESSION_KEY.'.slot'))->toBe($this->slotKey)
            ->and(session('url.intended'))->toBe(route('booking.create', $this->shop))
            ->and(Appointment::query()->count())->toBe(0);

        $this->actingAs($user)->get(route('verification.notice'))->assertSee(__('booking_flow.auth.verify_required'));
    });

    it('restores to the slot step when the kept time was taken meanwhile', function () {
        wizardAtReview($this)->call('confirm');
        foreach ([$this->world->anna, $this->world->bruno] as $member) {
            Appointment::factory()->forService($this->service)->forMember($member)->at(BookingWorld::at('10:00'))->create();
        }

        Livewire::actingAs($this->user)->test(BookingWizard::class, ['shop' => $this->shop])
            ->assertSet('step', 'slot')
            ->assertSet('date', BookingWorld::DAY)
            ->assertSee(__('booking_flow.errors.slot_taken'));
    });

    it('ignores an expired or other-shop pending selection', function () {
        wizardAtReview($this)->call('confirm');

        Livewire::actingAs($this->user)->test(BookingWizard::class, ['shop' => Shop::factory()->published()->create()])
            ->assertSet('step', 'service');
        expect(session()->has(PendingBooking::SESSION_KEY))->toBeTrue();

        CarbonImmutable::setTestNow(CarbonImmutable::now()->addMinutes(PendingBooking::TTL_MINUTES + 1));
        Livewire::actingAs($this->user)->test(BookingWizard::class, ['shop' => $this->shop])
            ->assertSet('step', 'service');
    });

    it('drops a kept member that is no longer eligible', function () {
        wizardAtReview($this, $this->world->anna)->call('confirm');
        $this->world->anna->forceFill(['is_active' => false])->save();

        Livewire::actingAs($this->user)->test(BookingWizard::class, ['shop' => $this->shop])
            ->assertSet('step', 'staff')
            ->assertSet('memberId', null)
            ->assertSee(__('booking_flow.errors.member_unavailable'));
    });
});
