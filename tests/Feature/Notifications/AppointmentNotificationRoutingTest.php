<?php

declare(strict_types=1);

use App\Actions\Account\DeleteAccount;
use App\Actions\Booking\CancelAppointment;
use App\Actions\Booking\ChangeAppointmentStatus;
use App\Actions\Booking\CreateAppointment;
use App\Actions\Booking\RescheduleAppointment;
use App\Enums\AppointmentSource;
use App\Enums\AppointmentStatus;
use App\Enums\NotificationAudience;
use App\Models\Appointment;
use App\Models\Customer;
use App\Models\Shop;
use App\Models\ShopMember;
use App\Models\User;
use App\Notifications\Appointments\AppointmentCancelled;
use App\Notifications\Appointments\AppointmentConfirmed;
use App\Notifications\Appointments\AppointmentNotification;
use App\Notifications\Appointments\AppointmentPending;
use App\Notifications\Appointments\AppointmentRescheduled;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Notifications\Dispatcher;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Notification;
use Tests\Support\BookingWorld as W;

beforeEach(function () {
    $this->w = W::create();
    $this->owner = ShopMember::factory()->for($this->w->shop)->owner()->create(['display_name' => 'Olga']);
    Notification::fake();
});

afterEach(fn () => CarbonImmutable::setTestNow());

function notifBookOnline(W $w, string $time = '10:00', ?ShopMember $member = null): Appointment
{
    return app(CreateAppointment::class)->handle($w->service, $w->customer, W::at($time), $member ?? $w->anna, AppointmentSource::Online, $w->user);
}

function notifBookManual(W $w, Customer $customer, string $time = '10:00', bool $override = false): Appointment
{
    return app(CreateAppointment::class)->handle($w->service, $customer, W::at($time), $w->anna, AppointmentSource::Manual, null, overrideAvailability: $override);
}

/** Users that received a notification of $class, by id. */
function notifiedUsers(string $class): array
{
    $ids = [];
    foreach ([User::query()->withTrashed()->get()] as $users) {
        foreach ($users as $user) {
            if (Notification::sent($user, $class)->isNotEmpty()) {
                $ids[] = $user->id;
            }
        }
    }
    sort($ids);

    return $ids;
}

function audienceOf(User $user, string $class): ?NotificationAudience
{
    /** @var AppointmentNotification|null $n */
    $n = Notification::sent($user, $class)->first();

    return $n?->audience;
}

it('queues every appointment notification after the commit', function (string $class) {
    $n = new $class(Appointment::factory()->create(), NotificationAudience::Customer, ...($class === AppointmentRescheduled::class ? [CarbonImmutable::now(), 1] : []));

    expect($n)->toBeInstanceOf(ShouldQueue::class)
        ->and($n->afterCommit)->toBeTrue()
        ->and($n->via(new AnonymousNotifiable))->toBe(['mail']);
})->with([AppointmentConfirmed::class, AppointmentPending::class, AppointmentRescheduled::class, AppointmentCancelled::class]);

it('online confirmed booking: customer + owners + assigned staff, nobody else', function () {
    $w = $this->w;
    $inactiveOwner = ShopMember::factory()->for($w->shop)->owner()->inactive()->create();
    $blockedOwner = ShopMember::factory()->for($w->shop)->owner()->create(['user_id' => User::factory()->blocked()]);
    ShopMember::factory()->for($w->shop)->owner()->withoutLogin()->create();
    $otherShop = Shop::factory()->active()->create();
    $otherOwner = ShopMember::factory()->for($otherShop)->owner()->create();

    notifBookOnline($w);

    $expected = [$w->user->id, $this->owner->user_id, $w->anna->user_id];
    sort($expected);

    expect(notifiedUsers(AppointmentConfirmed::class))->toBe($expected)
        ->and(audienceOf($w->user, AppointmentConfirmed::class))->toBe(NotificationAudience::Customer)
        ->and(audienceOf($this->owner->user, AppointmentConfirmed::class))->toBe(NotificationAudience::Shop)
        ->and(audienceOf($w->anna->user, AppointmentConfirmed::class))->toBe(NotificationAudience::Shop);

    Notification::assertNotSentTo([$w->bruno->user, $inactiveOwner->user, $blockedOwner->user, $otherOwner->user], AppointmentConfirmed::class);
    Notification::assertNothingSentTo(new AnonymousNotifiable);
    Notification::assertNotSentTo($w->user, AppointmentPending::class);
});

it('sends one shop e-mail to an owner who is also the assigned member', function () {
    $w = $this->w;
    $w->assign($this->owner);
    $this->owner->forceFill(['is_bookable' => true])->save();

    notifBookOnline($w, '10:00', $this->owner);

    Notification::assertSentToTimes($this->owner->user, AppointmentConfirmed::class, 1);
    Notification::assertNotSentTo($w->anna->user, AppointmentConfirmed::class);
});

it('online booking needing approval: pending to customer and shop', function () {
    $w = W::create(['auto_confirm' => false]);
    $owner = ShopMember::factory()->for($w->shop)->owner()->create();

    $appointment = notifBookOnline($w);

    expect($appointment->status)->toBe(AppointmentStatus::Pending);
    Notification::assertSentTo($w->user, AppointmentPending::class, fn ($n) => $n->audience === NotificationAudience::Customer);
    Notification::assertSentTo([$owner->user, $w->anna->user], AppointmentPending::class, fn ($n) => $n->audience === NotificationAudience::Shop);
    Notification::assertNotSentTo($w->user, AppointmentConfirmed::class);
});

it('approving a pending request tells the customer only', function () {
    $w = W::create(['auto_confirm' => false]);
    $owner = ShopMember::factory()->for($w->shop)->owner()->create();
    $appointment = notifBookOnline($w);
    Notification::fake();

    app(ChangeAppointmentStatus::class)->handle($appointment, AppointmentStatus::Confirmed, $owner->user);

    Notification::assertSentTo($w->user, AppointmentConfirmed::class, fn ($n) => $n->afterApproval && $n->audience === NotificationAudience::Customer);
    Notification::assertSentTimes(AppointmentConfirmed::class, 1);
});

it('sends nothing for completed and no-show', function () {
    $w = $this->w;
    $appointment = notifBookOnline($w);
    Notification::fake();
    CarbonImmutable::setTestNow(W::at('11:00'));

    app(ChangeAppointmentStatus::class)->handle($appointment, AppointmentStatus::NoShow, null);
    app(ChangeAppointmentStatus::class)->handle($appointment, AppointmentStatus::Completed, null);

    Notification::assertNothingSent();
});

it('manual booking: the customer only, never the shop', function () {
    $w = $this->w;

    notifBookManual($w, $w->customer);

    Notification::assertSentTo($w->user, AppointmentConfirmed::class, fn ($n) => $n->audience === NotificationAudience::Customer);
    Notification::assertSentTimes(AppointmentConfirmed::class, 1);
});

it('manual booking for a guest goes to the guest e-mail, or nowhere without one', function () {
    $w = $this->w;
    $guest = Customer::factory()->for($w->shop)->create(['email' => 'ospite@example.com', 'first_name' => 'Gina']);
    $noEmail = Customer::factory()->for($w->shop)->create(['email' => null]);

    notifBookManual($w, $guest, '10:00');
    Notification::assertSentOnDemand(AppointmentConfirmed::class, fn ($n, $channels, AnonymousNotifiable $notifiable) => $notifiable->routes['mail'] === ['ospite@example.com' => $guest->full_name]);

    Notification::fake();
    notifBookManual($w, $noEmail, '11:00');
    Notification::assertNothingSent();
});

it('never e-mails anonymised, deleted, blocked or deleted-account customers', function (string $case) {
    $w = $this->w;
    $customer = match ($case) {
        'anonymised' => Customer::factory()->for($w->shop)->create(['first_name' => 'Cliente eliminato', 'last_name' => null, 'email' => null, 'phone' => null]),
        'blocked' => Customer::factory()->for($w->shop)->forUser(User::factory()->blocked()->create())->create(),
        'deleted user' => tap(Customer::factory()->for($w->shop)->forUser($u = User::factory()->create())->create(), fn () => $u->delete()),
        'deleted profile' => tap(Customer::factory()->for($w->shop)->create(['email' => 'x@example.com']), fn ($c) => $c->delete()),
    };

    app(CreateAppointment::class)->handle($w->service, $customer, W::at('10:00'), $w->anna, AppointmentSource::Manual, null);

    Notification::assertNothingSent();
})->with(['anonymised', 'blocked', 'deleted user', 'deleted profile']);

it('rescheduled by the customer → shop; by the shop → customer', function () {
    $w = $this->w;
    $appointment = notifBookOnline($w);
    Notification::fake();

    app(RescheduleAppointment::class)->handle($appointment, W::at('11:00'), null, $w->user, byCustomer: true);

    Notification::assertSentTo([$this->owner->user, $w->anna->user], AppointmentRescheduled::class, fn ($n) => $n->audience === NotificationAudience::Shop
        && CarbonImmutable::parse($n->previousStartsAt)->equalTo(W::at('10:00')));
    Notification::assertNotSentTo($w->user, AppointmentRescheduled::class);

    Notification::fake();
    app(RescheduleAppointment::class)->handle($appointment, W::at('12:00'), null, $this->owner->user);

    Notification::assertSentTo($w->user, AppointmentRescheduled::class, fn ($n) => $n->audience === NotificationAudience::Customer);
    Notification::assertSentTimes(AppointmentRescheduled::class, 1);
});

it('a reassignment to another member counts as rescheduled, a pure resize does not', function () {
    $w = $this->w;
    $appointment = notifBookOnline($w);
    Notification::fake();

    app(RescheduleAppointment::class)->handle($appointment, W::at('10:00'), null, $this->owner->user, durationMinutes: 45);
    Notification::assertNothingSent();

    app(RescheduleAppointment::class)->handle($appointment, W::at('10:00'), $w->bruno, $this->owner->user);
    Notification::assertSentTo($w->user, AppointmentRescheduled::class, fn ($n) => $n->memberChanged);
});

it('cancelled by the customer → shop; by the shop → customer', function () {
    $w = $this->w;
    $first = notifBookOnline($w, '10:00');
    $second = notifBookOnline($w, '11:00');
    Notification::fake();

    app(CancelAppointment::class)->handle($first, $w->user, byCustomer: true);
    Notification::assertSentTo([$this->owner->user, $w->anna->user], AppointmentCancelled::class, fn ($n) => $n->audience === NotificationAudience::Shop);
    Notification::assertNotSentTo($w->user, AppointmentCancelled::class);

    Notification::fake();
    app(CancelAppointment::class)->handle($second, $this->owner->user, byCustomer: false, reason: 'Chiusura straordinaria');
    Notification::assertSentTo($w->user, AppointmentCancelled::class, fn ($n) => $n->audience === NotificationAudience::Customer);
    Notification::assertSentTimes(AppointmentCancelled::class, 1);
});

it('tells the shop when a deleted account cancels its future appointments', function () {
    $w = $this->w;
    notifBookOnline($w);
    Notification::fake();

    expect(app(DeleteAccount::class)->handle($w->user))->toBeTrue();

    Notification::assertSentTo([$this->owner->user, $w->anna->user], AppointmentCancelled::class, fn ($n) => $n->audience === NotificationAudience::Shop);
    Notification::assertNotSentTo($w->user, AppointmentCancelled::class);
});

it('sends nothing about appointments that have already started', function () {
    $w = $this->w;
    $appointment = notifBookOnline($w);
    Notification::fake();
    CarbonImmutable::setTestNow(W::at('10:05'));

    app(CancelAppointment::class)->handle($appointment, $this->owner->user, byCustomer: false);
    notifBookManual($w, $w->customer, '09:00', override: true);

    Notification::assertNothingSent();
});

it('sends nothing when the surrounding transaction rolls back', function () {
    $w = $this->w;

    try {
        DB::transaction(function () use ($w) {
            notifBookOnline($w);

            throw new RuntimeException('rollback');
        });
    } catch (RuntimeException) {
    }

    expect(Appointment::query()->count())->toBe(0);
    Notification::assertNothingSent();
});

it('never lets a notification failure break the booking', function () {
    Exceptions::fake();
    $this->app->instance(Dispatcher::class, new class implements Dispatcher
    {
        public function send($notifiables, $notification): void
        {
            throw new RuntimeException('mail down');
        }

        public function sendNow($notifiables, $notification, ?array $channels = null): void
        {
            throw new RuntimeException('mail down');
        }
    });

    $appointment = notifBookOnline($this->w);

    expect($appointment->exists)->toBeTrue();
    Exceptions::assertReported(fn (RuntimeException $e) => $e->getMessage() === 'mail down');
});
