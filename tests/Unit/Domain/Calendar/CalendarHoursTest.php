<?php

declare(strict_types=1);

use App\Domain\Calendar\CalendarHours;
use App\Domain\Hours\WeeklySchedule;

it('maps ISO weekdays to FullCalendar days and pads the visible window', function () {
    $hours = CalendarHours::from(WeeklySchedule::fromArray([
        1 => [['start' => '09:00', 'end' => '13:00'], ['start' => '15:00', 'end' => '19:30']],
        6 => [['start' => '08:30', 'end' => '12:00']],
        7 => [['start' => '10:00', 'end' => '12:00']],
    ]));

    expect($hours['businessHours'])->toBe([
        ['daysOfWeek' => [1], 'startTime' => '09:00', 'endTime' => '13:00'],
        ['daysOfWeek' => [1], 'startTime' => '15:00', 'endTime' => '19:30'],
        ['daysOfWeek' => [6], 'startTime' => '08:30', 'endTime' => '12:00'],
        ['daysOfWeek' => [0], 'startTime' => '10:00', 'endTime' => '12:00'],
    ])
        ->and($hours['slotMinTime'])->toBe('07:00:00')
        ->and($hours['slotMaxTime'])->toBe('21:00:00');
});

it('falls back to 07:00–21:00 without hours and never leaves the day', function () {
    expect(CalendarHours::from(WeeklySchedule::empty()))
        ->toMatchArray(['businessHours' => [], 'slotMinTime' => '07:00:00', 'slotMaxTime' => '21:00:00']);

    $late = CalendarHours::from(WeeklySchedule::fromArray([5 => [['start' => '00:30', 'end' => '23:45']]]));
    expect($late['slotMinTime'])->toBe('00:00:00')
        ->and($late['slotMaxTime'])->toBe('24:00:00');
});
