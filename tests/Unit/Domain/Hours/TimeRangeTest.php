<?php

declare(strict_types=1);

use App\Domain\Hours\InvalidSchedule;
use App\Domain\Hours\TimeRange;

it('parses HH:MM and DB TIME values', function () {
    $range = TimeRange::fromStrings('09:00', '13:30:00');

    expect($range->start())->toBe('09:00')
        ->and($range->end())->toBe('13:30')
        ->and($range->startMinutes)->toBe(540)
        ->and($range->durationMinutes())->toBe(270)
        ->and((string) $range)->toBe('09:00–13:30')
        ->and($range->toArray())->toBe(['start' => '09:00', 'end' => '13:30']);
});

it('rejects malformed times', function (string $value) {
    TimeRange::fromStrings($value, '23:00');
})->with(['9:00', '24:00', '12:60', '12:00:30', 'abc', ''])->throws(InvalidSchedule::class);

it('requires start before end (no empty or overnight ranges)', function (string $start, string $end) {
    try {
        TimeRange::fromStrings($start, $end);
        $this->fail('Expected InvalidSchedule');
    } catch (InvalidSchedule $e) {
        expect($e->reason)->toBe(InvalidSchedule::ORDER);
    }
})->with([
    'equal' => ['10:00', '10:00'],
    'reversed' => ['13:00', '09:00'],
    'overnight' => ['22:00', '02:00'],
]);

it('treats ranges as half-open for overlaps and containment', function () {
    $morning = TimeRange::fromStrings('09:00', '13:00');

    expect($morning->overlaps(TimeRange::fromStrings('13:00', '15:00')))->toBeFalse()
        ->and($morning->overlaps(TimeRange::fromStrings('12:55', '15:00')))->toBeTrue()
        ->and($morning->overlaps(TimeRange::fromStrings('08:00', '09:00')))->toBeFalse()
        ->and($morning->contains(TimeRange::fromStrings('09:00', '13:00')))->toBeTrue()
        ->and($morning->contains(TimeRange::fromStrings('10:00', '11:00')))->toBeTrue()
        ->and($morning->contains(TimeRange::fromStrings('08:55', '11:00')))->toBeFalse()
        ->and($morning->equals(TimeRange::fromStrings('09:00:00', '13:00:00')))->toBeTrue();
});
