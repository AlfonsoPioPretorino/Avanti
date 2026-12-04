<?php

declare(strict_types=1);

namespace App\Support;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\App;

/**
 * Display formatting for instants stored in UTC.
 *
 * Every method takes a CarbonInterface (any timezone, normally UTC as read from the DB) and the
 * target timezone (default: shop timezone Europe/Rome). The input is never mutated: conversion
 * happens on an immutable copy, only for display.
 *
 * Numeric formats are locale-independent (dd/MM/yyyy, HH:mm 24h). Long forms ("martedì 12 gennaio
 * 2027") use Carbon's isoFormat with the current app locale.
 */
final class DateFormat
{
    public const string DEFAULT_TIMEZONE = 'Europe/Rome';

    /** ISO day number (1 = Monday) => translation key suffix. */
    private const array WEEKDAY_KEYS = [
        1 => 'mon',
        2 => 'tue',
        3 => 'wed',
        4 => 'thu',
        5 => 'fri',
        6 => 'sat',
        7 => 'sun',
    ];

    private function __construct() {}

    /** "12/01/2027" */
    public static function date(CarbonInterface $at, string $timezone = self::DEFAULT_TIMEZONE): string
    {
        return self::local($at, $timezone)->format('d/m/Y');
    }

    /** "10:30" (24h) */
    public static function time(CarbonInterface $at, string $timezone = self::DEFAULT_TIMEZONE): string
    {
        return self::local($at, $timezone)->format('H:i');
    }

    /** "12/01/2027 10:30" */
    public static function dateTime(CarbonInterface $at, string $timezone = self::DEFAULT_TIMEZONE): string
    {
        return self::local($at, $timezone)->format('d/m/Y H:i');
    }

    /** "martedì 12/01" — for short customer copy ("Ti aspettiamo martedì 12/01 alle 10:30"). */
    public static function weekdayDayMonth(CarbonInterface $at, string $timezone = self::DEFAULT_TIMEZONE): string
    {
        return self::local($at, $timezone)->isoFormat('dddd DD/MM');
    }

    /** "martedì 12/01/2027" — e-mails ("martedì 12/01/2027 alle 15:00"). */
    public static function weekdayDate(CarbonInterface $at, string $timezone = self::DEFAULT_TIMEZONE): string
    {
        return self::local($at, $timezone)->isoFormat('dddd DD/MM/YYYY');
    }

    /** "martedì 12 gennaio 2027" */
    public static function longDate(CarbonInterface $at, string $timezone = self::DEFAULT_TIMEZONE): string
    {
        return self::local($at, $timezone)->isoFormat('dddd D MMMM YYYY');
    }

    /**
     * Translated short weekday names, week starting Monday, keyed by ISO day number (1 = Monday … 7 = Sunday).
     *
     * @return array<int, string>
     */
    public static function weekdaysShort(): array
    {
        $names = [];
        foreach (self::WEEKDAY_KEYS as $isoDay => $key) {
            $names[$isoDay] = (string) __('format.weekdays_short.'.$key);
        }

        return $names;
    }

    /** Short translated weekday name for an instant, in the target timezone ("mar"). */
    public static function weekdayShort(CarbonInterface $at, string $timezone = self::DEFAULT_TIMEZONE): string
    {
        return self::weekdaysShort()[self::local($at, $timezone)->isoWeekday()];
    }

    private static function local(CarbonInterface $at, string $timezone): CarbonImmutable
    {
        return CarbonImmutable::instance($at)
            ->setTimezone($timezone)
            ->locale(App::getLocale());
    }
}
