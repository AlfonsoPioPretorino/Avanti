<?php

declare(strict_types=1);

namespace App\Support;

use Carbon\CarbonImmutable;
use InvalidArgumentException;

/**
 * Italian national public holidays, used as closure suggestions (docs/03-DATA-MODEL.md, closures).
 * Local patron-saint days are not included: shops add them as manual closures.
 *
 * Dates are calendar dates only (midnight UTC, no timezone meaning): use ->toDateString().
 */
final class ItalianHolidays
{
    /** key => [month, day] for the fixed-date holidays. Easter-based ones are computed. */
    private const array FIXED = [
        'capodanno' => [1, 1],
        'epifania' => [1, 6],
        'liberazione' => [4, 25],
        'lavoro' => [5, 1],
        'repubblica' => [6, 2],
        'ferragosto' => [8, 15],
        'ognissanti' => [11, 1],
        'immacolata' => [12, 8],
        'natale' => [12, 25],
        'santo_stefano' => [12, 26],
    ];

    private function __construct() {}

    /**
     * All national holidays of the year, sorted by date (Easter and Liberazione may fall on the same
     * day, e.g. 2038-04-25: both entries are kept, with distinct keys).
     *
     * @return list<array{date: CarbonImmutable, key: string, name: string}>
     */
    public static function forYear(int $year): array
    {
        $easter = self::easter($year);

        $holidays = [
            ['date' => $easter, 'key' => 'pasqua'],
            ['date' => $easter->addDay(), 'key' => 'pasquetta'],
        ];

        foreach (self::FIXED as $key => [$month, $day]) {
            $holidays[] = ['date' => CarbonImmutable::create($year, $month, $day, 0, 0, 0, 'UTC'), 'key' => $key];
        }

        usort($holidays, fn (array $a, array $b): int => [$a['date']->toDateString(), $a['key']] <=> [$b['date']->toDateString(), $b['key']]);

        return array_map(
            fn (array $holiday): array => [
                'date' => $holiday['date'],
                'key' => $holiday['key'],
                'name' => (string) __('holidays.'.$holiday['key']),
            ],
            $holidays,
        );
    }

    /**
     * Gregorian Easter Sunday (Anonymous Gregorian algorithm, a.k.a. Meeus/Jones/Butcher).
     * Implemented in plain PHP on purpose: the `calendar` extension (easter_date) is not guaranteed.
     */
    public static function easter(int $year): CarbonImmutable
    {
        if ($year < 1583 || $year > 9999) {
            throw new InvalidArgumentException("Year [{$year}] is outside the Gregorian range supported.");
        }

        $a = $year % 19;
        $b = intdiv($year, 100);
        $c = $year % 100;
        $d = intdiv($b, 4);
        $e = $b % 4;
        $f = intdiv($b + 8, 25);
        $g = intdiv($b - $f + 1, 3);
        $h = (19 * $a + $b - $d - $g + 15) % 30;
        $i = intdiv($c, 4);
        $k = $c % 4;
        $l = (32 + 2 * $e + 2 * $i - $h - $k) % 7;
        $m = intdiv($a + 11 * $h + 22 * $l, 451);
        $month = intdiv($h + $l - 7 * $m + 114, 31);
        $day = (($h + $l - 7 * $m + 114) % 31) + 1;

        return CarbonImmutable::create($year, $month, $day, 0, 0, 0, 'UTC');
    }
}
