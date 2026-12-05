<?php

declare(strict_types=1);

use App\Actions\Rating\DeleteRating;
use App\Actions\Rating\SubmitRating;
use App\Enums\AppointmentStatus;
use App\Enums\RatingStatus;
use App\Models\Appointment;
use App\Models\Customer;
use App\Models\Shop;
use App\Models\ShopRating;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Tests\Support\RatingFixtures;

beforeEach(function () {
    CarbonImmutable::setTestNow(CarbonImmutable::parse('2027-01-10 11:00', 'UTC'));
    $this->shop = RatingFixtures::shop();
    $this->user = User::factory()->create();
    $this->submit = app(SubmitRating::class);
});

afterEach(fn () => CarbonImmutable::setTestNow());

function ratingError(Closure $callback): ?string
{
    try {
        $callback();
    } catch (ValidationException $e) {
        return (string) collect($e->errors())->flatten()->first();
    }

    return null;
}

it('creates a rating for a completed visit and updates the shop aggregate', function () {
    $visit = RatingFixtures::visit($this->shop, $this->user, '2027-01-08 09:00');

    $rating = $this->submit->handle($this->user, $this->shop, 4, "  Ottimo taglio,\r\nconsigliato!  ");

    expect($rating->stars)->toBe(4)
        ->and($rating->body)->toBe("Ottimo taglio,\nconsigliato!")
        ->and($rating->appointment_id)->toBe($visit->id)
        ->and($rating->customer_id)->toBe($visit->customer_id)
        ->and($rating->visited_at->equalTo($visit->starts_at))->toBeTrue()
        ->and($rating->status)->toBe(RatingStatus::Published)
        ->and($rating->edited_at)->toBeNull()
        ->and($this->shop->fresh()->rating_count)->toBe(1)
        ->and($this->shop->fresh()->rating_avg)->toBe('4.00');
});

it('refuses users without a completed visit', function (AppointmentStatus $status) {
    RatingFixtures::visit($this->shop, $this->user, '2027-01-08 09:00', $status);

    expect(ratingError(fn () => $this->submit->handle($this->user, $this->shop, 5, null)))
        ->toBe(__('ratings.eligibility.no_visit'))
        ->and(ShopRating::query()->withoutGlobalScopes()->count())->toBe(0);
})->with([
    'confirmed (not yet completed)' => [AppointmentStatus::Confirmed],
    'no show' => [AppointmentStatus::NoShow],
    'cancelled' => [AppointmentStatus::CancelledByShop],
]);

it('refuses a guest profile created by the shop even with the same e-mail', function () {
    $guest = Customer::factory()->for($this->shop)->create(['email' => $this->user->email, 'user_id' => null]);
    Appointment::factory()->forCustomer($guest)->at('2027-01-08 09:00')->status(AppointmentStatus::Completed)->create();

    expect(ratingError(fn () => $this->submit->handle($this->user, $this->shop, 5, null)))->toBe(__('ratings.eligibility.no_visit'));
});

it('refuses unverified and blocked users', function () {
    $unverified = User::factory()->unverified()->create();
    $blocked = User::factory()->blocked()->create();
    RatingFixtures::visit($this->shop, $unverified, '2027-01-08 09:00');
    RatingFixtures::visit($this->shop, $blocked, '2027-01-08 10:00');

    expect(ratingError(fn () => $this->submit->handle($unverified, $this->shop, 5, null)))->toBe(__('ratings.eligibility.unverified'))
        ->and(ratingError(fn () => $this->submit->handle($blocked, $this->shop, 5, null)))->toBe(__('ratings.eligibility.blocked'));
});

it('refuses shops that are not public', function () {
    $draft = Shop::factory()->create();
    RatingFixtures::visit($draft, $this->user, '2027-01-08 09:00');

    expect(ratingError(fn () => $this->submit->handle($this->user, $draft, 5, null)))->toBe(__('ratings.eligibility.shop_unavailable'));
});

it('accepts day 60 after the visit and refuses day 61 (local days)', function () {
    // Visit 11/11/2026 10:00 Rome: last day 10/01/2027 (Rome).
    RatingFixtures::visit($this->shop, $this->user, CarbonImmutable::parse('2026-11-11 10:00', 'Europe/Rome')->utc());

    CarbonImmutable::setTestNow(CarbonImmutable::parse('2027-01-10 23:59', 'Europe/Rome'));
    expect($this->submit->handle($this->user, $this->shop, 5, null)->stars)->toBe(5);

    CarbonImmutable::setTestNow(CarbonImmutable::parse('2027-01-11 00:00', 'Europe/Rome'));
    expect(ratingError(fn () => $this->submit->handle($this->user, $this->shop, 3, null)))->toBe(__('ratings.eligibility.window_closed'))
        ->and(ShopRating::query()->withoutGlobalScopes()->sole()->stars)->toBe(5);
});

it('keeps one rating per user and shop: a second submission edits it', function () {
    RatingFixtures::visit($this->shop, $this->user, '2027-01-08 09:00');

    $first = $this->submit->handle($this->user, $this->shop, 2, 'Lento');
    CarbonImmutable::setTestNow(CarbonImmutable::parse('2027-01-11 09:00', 'UTC'));
    $second = $this->submit->handle($this->user, $this->shop, 4, 'Meglio del previsto');

    expect($second->id)->toBe($first->id)
        ->and(ShopRating::query()->withoutGlobalScopes()->count())->toBe(1)
        ->and($second->fresh()->stars)->toBe(4)
        ->and($second->fresh()->edited_at?->toDateString())->toBe('2027-01-11')
        ->and($this->shop->fresh()->rating_avg)->toBe('4.00');
});

it('does not mark an unchanged resubmission as edited', function () {
    RatingFixtures::visit($this->shop, $this->user, '2027-01-08 09:00');
    $this->submit->handle($this->user, $this->shop, 4, 'Bene');

    expect($this->submit->handle($this->user, $this->shop, 4, ' Bene ')->edited_at)->toBeNull();
});

it('refuses edits outside the window but reopens it with a new visit', function () {
    RatingFixtures::visit($this->shop, $this->user, '2026-10-01 09:00');
    CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-10-05 09:00', 'UTC'));
    $this->submit->handle($this->user, $this->shop, 3, null);

    CarbonImmutable::setTestNow(CarbonImmutable::parse('2027-01-10 09:00', 'UTC'));
    expect(ratingError(fn () => $this->submit->handle($this->user, $this->shop, 5, null)))->toBe(__('ratings.eligibility.window_closed'));

    $newVisit = RatingFixtures::visit($this->shop, $this->user, '2027-01-09 15:00');
    $rating = $this->submit->handle($this->user, $this->shop, 5, null);

    expect($rating->stars)->toBe(5)->and($rating->appointment_id)->toBe($newVisit->id);
});

it('still lets the user rate after the shop deleted their customer profile', function () {
    $visit = RatingFixtures::visit($this->shop, $this->user, '2027-01-08 09:00');
    Customer::query()->withoutGlobalScopes()->findOrFail($visit->customer_id)->delete();

    expect($this->submit->handle($this->user, $this->shop, 1, 'Pessimo')->stars)->toBe(1);
});

it('validates stars and text length', function () {
    RatingFixtures::visit($this->shop, $this->user, '2027-01-08 09:00');

    expect(ratingError(fn () => $this->submit->handle($this->user, $this->shop, 0, null)))->toBe(__('ratings.errors.stars'))
        ->and(ratingError(fn () => $this->submit->handle($this->user, $this->shop, 6, null)))->toBe(__('ratings.errors.stars'))
        ->and(ratingError(fn () => $this->submit->handle($this->user, $this->shop, '4.5', null)))->toBe(__('ratings.errors.stars'))
        ->and(ratingError(fn () => $this->submit->handle($this->user, $this->shop, 5, str_repeat('a', 1001))))->toBe(__('ratings.errors.body_max', ['max' => 1000]))
        ->and($this->submit->handle($this->user, $this->shop, '5', str_repeat('à', 1000))->body)->toHaveLength(1000);
});

it('takes stars only in health categories', function () {
    $clinic = RatingFixtures::shop(health: true);
    RatingFixtures::visit($clinic, $this->user, '2027-01-08 09:00');

    expect(ratingError(fn () => $this->submit->handle($this->user, $clinic, 5, 'Mi ha curato la schiena')))->toBe(__('ratings.errors.health_text'))
        ->and($this->submit->handle($this->user, $clinic, 5, '   ')->body)->toBeNull();
});

it('limits submissions per user and hour', function () {
    RatingFixtures::visit($this->shop, $this->user, '2027-01-08 09:00');

    foreach (range(1, 10) as $stars) {
        $this->submit->handle($this->user, $this->shop, ($stars % 5) + 1, null);
    }

    expect(ratingError(fn () => $this->submit->handle($this->user, $this->shop, 5, null)))->toBe(__('ratings.errors.too_many'));

    RateLimiter::clear('rating-submit:'.$this->user->id);
});

it('keeps a hidden rating hidden when the author edits it', function () {
    RatingFixtures::visit($this->shop, $this->user, '2027-01-08 09:00');
    $rating = $this->submit->handle($this->user, $this->shop, 1, 'Insulto');
    $rating->forceFill(['status' => RatingStatus::Hidden, 'hidden_reason' => 'Offensivo'])->save();

    $this->submit->handle($this->user, $this->shop, 2, 'Testo corretto');

    expect($rating->fresh()->status)->toBe(RatingStatus::Hidden)
        ->and($this->shop->fresh()->rating_count)->toBe(0);
});

it('lets the author delete their rating at any time, and only them', function () {
    RatingFixtures::visit($this->shop, $this->user, '2026-06-01 09:00');
    CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-06-02 09:00', 'UTC'));
    $rating = $this->submit->handle($this->user, $this->shop, 5, null);
    CarbonImmutable::setTestNow(CarbonImmutable::parse('2027-01-10 09:00', 'UTC'));

    expect(fn () => app(DeleteRating::class)->handle(User::factory()->create(), $rating))->toThrow(AuthorizationException::class);

    app(DeleteRating::class)->handle($this->user, $rating);

    expect(ShopRating::query()->withoutGlobalScopes()->count())->toBe(0)
        ->and($this->shop->fresh()->rating_count)->toBe(0)
        ->and($this->shop->fresh()->rating_avg)->toBeNull();
});
