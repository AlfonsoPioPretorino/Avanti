<?php

declare(strict_types=1);

use App\Domain\Hours\EffectiveSchedule;
use App\Domain\Hours\InvalidSchedule;
use App\Domain\Hours\WeeklySchedule;
use App\Models\OpeningHour;
use App\Models\WorkingHour;

it('normalises to seven ISO days with ranges sorted by start', function () {
    $schedule = WeeklySchedule::fromArray([
        1 => [['start' => '15:00', 'end' => '19:30'], ['start' => '09:00', 'end' => '13:00']],
        6 => [['start' => '09:00', 'end' => '12:00']],
    ]);

    expect(array_keys($schedule->days()))->toBe([1, 2, 3, 4, 5, 6, 7])
        ->and($schedule->toArray()[1])->toBe([['start' => '09:00', 'end' => '13:00'], ['start' => '15:00', 'end' => '19:30']])
        ->and($schedule->forDay(2))->toBe([])
        ->and($schedule->isOpenOn(1))->toBeTrue()
        ->and($schedule->isOpenOn(7))->toBeFalse()
        ->and($schedule->isEmpty())->toBeFalse()
        ->and($schedule->toRows())->toBe([
            ['day_of_week' => 1, 'start' => '09:00', 'end' => '13:00'],
            ['day_of_week' => 1, 'start' => '15:00', 'end' => '19:30'],
            ['day_of_week' => 6, 'start' => '09:00', 'end' => '12:00'],
        ]);
});

it('is empty when no day has ranges', function () {
    expect(WeeklySchedule::empty()->isEmpty())->toBeTrue()
        ->and(WeeklySchedule::fromArray([3 => []])->isEmpty())->toBeTrue();
});

it('rejects overlapping ranges on the same day but allows adjacent ones', function () {
    expect(WeeklySchedule::fromArray([2 => [['start' => '09:00', 'end' => '13:00'], ['start' => '13:00', 'end' => '15:00']]])->forDay(2))
        ->toHaveCount(2);

    try {
        WeeklySchedule::fromArray([2 => [['start' => '09:00', 'end' => '13:00'], ['start' => '12:00', 'end' => '15:00']]]);
        $this->fail('Expected InvalidSchedule');
    } catch (InvalidSchedule $e) {
        expect($e->reason)->toBe(InvalidSchedule::OVERLAP)->and($e->day)->toBe(2);
    }
});

it('rejects days outside 1..7', function (int $day) {
    WeeklySchedule::fromArray([$day => [['start' => '09:00', 'end' => '13:00']]]);
})->with([0, 8])->throws(InvalidSchedule::class);

it('builds from opening and working hour rows', function () {
    $opening = WeeklySchedule::fromRows([
        new OpeningHour(['day_of_week' => 5, 'opens_at' => '15:00:00', 'closes_at' => '19:30:00']),
        new OpeningHour(['day_of_week' => 5, 'opens_at' => '09:00:00', 'closes_at' => '13:00:00']),
    ]);
    $working = WeeklySchedule::fromRows([
        new WorkingHour(['day_of_week' => 7, 'starts_at' => '10:00:00', 'ends_at' => '12:00:00']),
    ]);

    expect($opening->toArray()[5])->toBe([['start' => '09:00', 'end' => '13:00'], ['start' => '15:00', 'end' => '19:30']])
        ->and($working->toArray()[7])->toBe([['start' => '10:00', 'end' => '12:00']]);
});

it('reports the days with ranges outside given bounds', function () {
    $opening = WeeklySchedule::fromArray([
        1 => [['start' => '09:00', 'end' => '13:00'], ['start' => '15:00', 'end' => '19:00']],
        2 => [['start' => '09:00', 'end' => '19:00']],
    ]);
    $working = WeeklySchedule::fromArray([
        1 => [['start' => '09:00', 'end' => '13:00'], ['start' => '15:00', 'end' => '19:00']], // inside
        2 => [['start' => '08:00', 'end' => '12:00']], // starts before opening
        3 => [['start' => '10:00', 'end' => '12:00']], // shop closed on Wednesday
    ]);
    $acrossBreak = WeeklySchedule::fromArray([1 => [['start' => '12:00', 'end' => '16:00']]]);

    expect($working->daysOutside($opening))->toBe([2, 3])
        ->and($acrossBreak->daysOutside($opening))->toBe([1]);
});

describe('inheritance rule (EffectiveSchedule)', function () {
    it('uses the shop opening hours when the member has no working hours at all', function () {
        $opening = WeeklySchedule::fromArray([1 => [['start' => '09:00', 'end' => '19:00']]]);

        expect(EffectiveSchedule::resolve(WeeklySchedule::empty(), $opening))->toBe($opening);
    });

    it('uses only the member hours as soon as one range exists (no per-day inheritance)', function () {
        $opening = WeeklySchedule::fromArray([
            1 => [['start' => '09:00', 'end' => '19:00']],
            2 => [['start' => '09:00', 'end' => '19:00']],
        ]);
        $working = WeeklySchedule::fromArray([1 => [['start' => '10:00', 'end' => '14:00']]]);

        $effective = EffectiveSchedule::resolve($working, $opening);

        expect($effective)->toBe($working)
            ->and($effective->isOpenOn(2))->toBeFalse();
    });
});
