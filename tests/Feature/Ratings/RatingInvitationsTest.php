<?php

declare(strict_types=1);

use App\Actions\Account\DeleteAccount;
use App\Actions\Account\ExportUserData;
use App\Actions\Scheduler\SendRatingInvitations;
use App\Enums\AppointmentStatus;
use App\Models\Appointment;
use App\Models\AuditLog;
use App\Models\RatingReport;
use App\Models\Shop;
use App\Models\ShopRating;
use App\Models\User;
use App\Notifications\Ratings\RatingInvitation;
use App\Notifications\Ratings\RatingReplied;
use Carbon\CarbonImmutable;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Mail\Markdown;
use Illuminate\Support\Facades\Notification;
use Tests\Support\RatingFixtures;

/** 10:00 in Rome on the given local date (the scheduled run). */
function invitationRun(string $localDate): int
{
    return app(SendRatingInvitations::class)->handle(CarbonImmutable::parse($localDate.' 10:00', 'Europe/Rome'));
}

beforeEach(function () {
    Notification::fake();
    $this->shop = RatingFixtures::shop();
    $this->user = User::factory()->create();
});

afterEach(fn () => CarbonImmutable::setTestNow());

describe('invitations', function () {
    it('invites the day after a completed visit, once', function () {
        $visit = RatingFixtures::visit($this->shop, $this->user, CarbonImmutable::parse('2027-03-09 18:30', 'Europe/Rome')->utc());

        expect(invitationRun('2027-03-10'))->toBe(1)
            ->and(invitationRun('2027-03-10'))->toBe(0)
            ->and($visit->fresh()->rating_invited_at)->not->toBeNull();

        Notification::assertSentToTimes($this->user, RatingInvitation::class, 1);
    });

    it('uses the local day: a visit at 00:30 Rome belongs to that day, not the UTC one', function () {
        RatingFixtures::visit($this->shop, $this->user, CarbonImmutable::parse('2027-03-10 00:30', 'Europe/Rome')->utc());

        expect(invitationRun('2027-03-10'))->toBe(0)
            ->and(invitationRun('2027-03-11'))->toBe(1);
    });

    it('works across the DST change', function () {
        // 28/03/2027 is the switch to summer time in Rome.
        RatingFixtures::visit($this->shop, $this->user, CarbonImmutable::parse('2027-03-28 23:30', 'Europe/Rome')->utc());

        expect(invitationRun('2027-03-29'))->toBe(1);
    });

    it('skips visits that are not completed, other days, guests, opted-out or blocked users and private shops', function () {
        RatingFixtures::visit($this->shop, User::factory()->create(), '2027-03-09 10:00', AppointmentStatus::NoShow);
        RatingFixtures::visit($this->shop, User::factory()->create(), '2027-03-08 10:00');
        RatingFixtures::visit($this->shop, User::factory()->create(['notify_rating_invitations' => false]), '2027-03-09 10:00');
        RatingFixtures::visit($this->shop, User::factory()->blocked()->create(), '2027-03-09 10:00');
        RatingFixtures::visit($this->shop, User::factory()->unverified()->create(), '2027-03-09 10:00');
        RatingFixtures::visit(Shop::factory()->active()->create(), User::factory()->create(), '2027-03-09 10:00');
        Appointment::factory()->for($this->shop)->at('2027-03-09 10:00')->status(AppointmentStatus::Completed)->create(); // guest

        expect(invitationRun('2027-03-10'))->toBe(0);
        Notification::assertNothingSent();
    });

    it('does not invite the same user for the same shop twice within 60 days, nor after a recent rating', function () {
        RatingFixtures::visit($this->shop, $this->user, '2027-03-09 10:00');
        expect(invitationRun('2027-03-10'))->toBe(1);

        // A weekly customer: the next visits are not invited, and do not restart the throttle.
        RatingFixtures::visit($this->shop, $this->user, '2027-03-16 10:00');
        RatingFixtures::visit($this->shop, $this->user, '2027-04-20 10:00');
        expect(invitationRun('2027-03-17'))->toBe(0)
            ->and(invitationRun('2027-04-21'))->toBe(0);

        RatingFixtures::visit($this->shop, $this->user, '2027-05-11 10:00');
        expect(invitationRun('2027-05-12'))->toBe(1);

        $rater = User::factory()->create();
        ShopRating::factory()->for($this->shop)->for($rater)->create(['created_at' => '2027-04-01 10:00:00']);
        RatingFixtures::visit($this->shop, $rater, '2027-05-11 11:00');
        expect(invitationRun('2027-05-12'))->toBe(0);
    });

    it('runs through the artisan command at 10:00 Rome', function () {
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2027-03-10 10:00', 'Europe/Rome'));
        RatingFixtures::visit($this->shop, $this->user, '2027-03-09 10:00');

        $this->artisan('avanti:rating-invitations')->expectsOutputToContain('Invitations sent: 1.')->assertSuccessful();

        $event = collect(app(Schedule::class)->events())
            ->first(fn ($event) => str_contains((string) $event->command, 'avanti:rating-invitations'));

        expect($event->expression)->toBe('0 10 * * *')->and($event->timezone)->toBe('Europe/Rome');
    });

    it('renders an Italian e-mail with the rating link and a one-click opt-out', function () {
        $this->shop->forceFill(['name' => 'Bottega [clicca](https://evil.example)'])->save();
        $visit = RatingFixtures::visit($this->shop, $this->user, '2027-03-09 10:00');

        $mail = (new RatingInvitation($this->shop, $visit))->toMail($this->user);
        $html = (string) $mail->render();
        $text = (string) app(Markdown::class)->renderText($mail->markdown, $mail->data());

        expect($mail->subject)->toStartWith('Com’è andata da')
            ->and($html)->toContain(route('ratings.create', $this->shop))
            ->toContain('/notifiche/valutazioni/'.$this->user->id.'?signature=')
            ->toContain(__('ratings.mail.unsubscribe'))
            ->not->toContain('href="https://evil.example')
            ->and($text)->toContain('09/03/2027');
    });

    it('is not sent once the user has opted out in the meantime', function () {
        $this->user->forceFill(['notify_rating_invitations' => false])->save();

        expect((new RatingInvitation($this->shop, RatingFixtures::visit($this->shop, $this->user, '2027-03-09 10:00')))->shouldSend($this->user, 'mail'))->toBeFalse()
            ->and((new RatingReplied(ShopRating::factory()->for($this->shop)->create()))->shouldSend($this->user, 'mail'))->toBeFalse();
    });
});

describe('GDPR', function () {
    it('exports the user’s ratings, replies received and reports filed', function () {
        ShopRating::factory()->for($this->shop)->for($this->user)->withReply('Grazie!')->stars(4)->create(['body' => 'Bene']);
        RatingReport::factory()->create(['reporter_user_id' => $this->user->id, 'reason' => 'spam', 'note' => 'pubblicità']);

        $data = app(ExportUserData::class)->handle($this->user);

        expect($data['format_version'])->toBe(2)
            ->and($data['ratings'][0])->toMatchArray(['shop' => $this->shop->name, 'stars' => 4, 'text' => 'Bene', 'reply' => 'Grazie!', 'status' => 'published'])
            ->and($data['rating_reports'][0])->toMatchArray(['reason' => 'spam', 'note' => 'pubblicità', 'resolved' => false]);
    });

    it('deletes the user’s ratings and reports with the account and fixes the aggregates', function () {
        ShopRating::factory()->for($this->shop)->for($this->user)->stars(1)->create();
        $other = ShopRating::factory()->for($this->shop)->stars(5)->create();
        RatingFixtures::ratings($this->shop, [5]);
        RatingReport::factory()->create(['reporter_user_id' => $this->user->id, 'shop_rating_id' => $other->id]);

        expect($this->shop->fresh()->rating_count)->toBe(3);

        app(DeleteAccount::class)->handle($this->user);

        expect(ShopRating::query()->withoutGlobalScopes()->where('user_id', $this->user->id)->exists())->toBeFalse()
            ->and(RatingReport::query()->where('reporter_user_id', $this->user->id)->exists())->toBeFalse()
            ->and($this->shop->fresh()->rating_count)->toBe(2)
            ->and($this->shop->fresh()->rating_avg)->toBe('5.00')
            ->and(AuditLog::query()->where('action', 'account.deleted')->sole()->changes['ratings'])->toBe(1);
    });
});
