<?php

declare(strict_types=1);

use App\Domain\Ratings\AuthorName;
use App\Domain\Ratings\RatingEligibility;
use App\Domain\Ratings\RatingScore;
use App\Domain\Ratings\RatingSummary;
use App\Domain\Ratings\RatingWindow;
use App\Models\User;
use Carbon\CarbonImmutable;

const RATING_TZ = 'Europe/Rome';

function romeTime(string $local): CarbonImmutable
{
    return CarbonImmutable::parse($local, RATING_TZ)->utc();
}

describe('RatingWindow', function () {
    it('closes at the start of the 61st local day after the visit', function () {
        // Visit 12/11/2026 at 18:30 Rome: last day is 11/01/2027, closed from 12/01 00:00 Rome.
        $visit = romeTime('2026-11-12 18:30');

        expect(RatingWindow::closesAt($visit, RATING_TZ)->toIso8601String())->toBe(romeTime('2027-01-12 00:00')->toIso8601String())
            ->and(RatingWindow::lastDay($visit, RATING_TZ)->format('d/m/Y'))->toBe('11/01/2027')
            ->and(RatingWindow::isOpen($visit, RATING_TZ, romeTime('2027-01-11 23:59:59')))->toBeTrue()
            ->and(RatingWindow::isOpen($visit, RATING_TZ, romeTime('2027-01-12 00:00')))->toBeFalse();
    });

    it('counts local days across the spring DST change', function () {
        // 60 days after 01/03/2027 crosses the switch to summer time (28/03/2027).
        $visit = romeTime('2027-03-01 09:00');

        expect(RatingWindow::isOpen($visit, RATING_TZ, romeTime('2027-04-30 23:59')))->toBeTrue()
            ->and(RatingWindow::isOpen($visit, RATING_TZ, romeTime('2027-05-01 00:00')))->toBeFalse()
            ->and(RatingWindow::closesAt($visit, RATING_TZ)->format('H:i'))->toBe('22:00'); // 00:00 CEST = 22:00 UTC
    });

    it('counts local days across the autumn DST change', function () {
        $visit = romeTime('2026-09-01 23:30'); // 21:30 UTC, still 1 September in Rome

        expect(RatingWindow::lastDay($visit, RATING_TZ)->format('d/m/Y'))->toBe('31/10/2026')
            ->and(RatingWindow::isOpen($visit, RATING_TZ, romeTime('2026-10-31 23:59')))->toBeTrue()
            ->and(RatingWindow::isOpen($visit, RATING_TZ, romeTime('2026-11-01 00:00')))->toBeFalse()
            ->and(RatingWindow::closesAt($visit, RATING_TZ)->format('H:i'))->toBe('23:00'); // 00:00 CET = 23:00 UTC
    });

    it('uses the local day of a visit that is still the previous day in UTC', function () {
        // 00:30 Rome on 15/06 is 22:30 UTC on 14/06: the window counts from 15/06.
        $visit = romeTime('2027-06-15 00:30');

        expect(RatingWindow::lastDay($visit, RATING_TZ)->format('d/m/Y'))->toBe('14/08/2027');
    });
});

describe('RatingEligibility::decide', function () {
    $now = romeTime('2027-01-10 12:00');

    it('allows a verified user inside the window', function () use ($now) {
        $result = RatingEligibility::decide(true, false, true, romeTime('2026-12-01 10:00'), RATING_TZ, $now);

        expect($result->status)->toBe(RatingEligibility::OK)->and($result->allowed())->toBeTrue();
    });

    it('refuses in a fixed order: blocked, unverified, shop, visit, window', function (bool $verified, bool $blocked, bool $shopPublic, ?string $visit, string $expected) use ($now) {
        $result = RatingEligibility::decide($verified, $blocked, $shopPublic, $visit === null ? null : romeTime($visit), RATING_TZ, $now);

        expect($result->status)->toBe($expected)->and($result->allowed())->toBeFalse();
    })->with([
        'blocked' => [true, true, true, '2026-12-01 10:00', RatingEligibility::BLOCKED],
        'unverified' => [false, false, true, '2026-12-01 10:00', RatingEligibility::UNVERIFIED],
        'shop not public' => [true, false, false, '2026-12-01 10:00', RatingEligibility::SHOP_UNAVAILABLE],
        'no completed visit' => [true, false, true, null, RatingEligibility::NO_VISIT],
        'day 61 after the visit' => [true, false, true, '2026-11-10 10:00', RatingEligibility::WINDOW_CLOSED],
    ]);

    it('still allows on day 60 after the visit', function () use ($now) {
        // 11/11/2026 + 60 days = 10/01/2027 (today).
        expect(RatingEligibility::decide(true, false, true, romeTime('2026-11-11 10:00'), RATING_TZ, $now)->allowed())->toBeTrue();
    });
});

describe('RatingScore', function () {
    it('ranks 4,8 from 200 ratings above 5,0 from 3', function () {
        $mean = 4.0;

        expect(RatingScore::weighted(4.8 * 200, 200, $mean))->toBeGreaterThan(RatingScore::weighted(15, 3, $mean))
            ->and(RatingScore::weighted(0, 0, $mean))->toBe($mean)
            ->and(round(RatingScore::weighted(15, 3, $mean), 3))->toBe(4.375); // (5*4 + 15) / 8
    });
});

describe('AuthorName', function () {
    it('shows the first name and the last initial', function (string $first, string $last, string $expected) {
        $user = new User(['first_name' => $first, 'last_name' => $last]);

        expect(AuthorName::for($user, false))->toBe($expected);
    })->with([
        ['Giulia', 'Bianchi', 'Giulia B.'],
        ['Luca', 'älvarez', 'Luca Ä.'],
        ['Anna', '', 'Anna'],
    ]);

    it('never shows a name in a health category', function () {
        expect(AuthorName::for(new User(['first_name' => 'Giulia', 'last_name' => 'Bianchi']), true))->toBe('Paziente verificato')
            ->and(AuthorName::for(null, false))->toBe('Cliente');
    });
});

describe('RatingSummary', function () {
    it('shows the average only from 3 ratings', function () {
        expect((new RatingSummary(2, 5.0))->showsAverage())->toBeFalse()
            ->and((new RatingSummary(3, 4.67))->showsAverage())->toBeTrue()
            ->and((new RatingSummary(3, 4.67))->averageLabel())->toBe('4,7')
            ->and((new RatingSummary(3, 4.67))->roundedStars())->toBe(4.5)
            ->and((new RatingSummary(1280, 4.6))->countLabel())->toBe('1.280 valutazioni')
            ->and((new RatingSummary(1, 4.0))->toArray()['label'])->toBe('Nuovo su Avanti');
    });
});
