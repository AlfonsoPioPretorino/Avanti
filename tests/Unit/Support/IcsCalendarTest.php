<?php

declare(strict_types=1);

use App\Support\IcsCalendar;
use Carbon\CarbonImmutable;

it('writes a VCALENDAR with one VEVENT in UTC with CRLF line endings', function () {
    $ics = (new IcsCalendar)->addEvent(
        uid: '01JABCDEF@avanti',
        start: CarbonImmutable::parse('2027-07-12 10:00', 'Europe/Rome'),
        end: CarbonImmutable::parse('2027-07-12 10:30', 'Europe/Rome'),
        summary: 'Taglio — Barberia',
        location: 'Via Roma 1, 00100 Roma (RM)',
        description: "Con: Anna\nTelefono: +39 06 123",
        status: 'TENTATIVE',
        stamp: CarbonImmutable::parse('2027-07-01 08:00:00', 'UTC'),
    )->render();

    expect($ics)->toStartWith("BEGIN:VCALENDAR\r\nVERSION:2.0\r\nPRODID:")
        ->toEndWith("END:VEVENT\r\nEND:VCALENDAR\r\n")
        ->toContain("UID:01JABCDEF@avanti\r\n")
        ->toContain("DTSTAMP:20270701T080000Z\r\n")
        ->toContain("DTSTART:20270712T080000Z\r\n") // CEST = UTC+2
        ->toContain("DTEND:20270712T083000Z\r\n")
        ->toContain("SUMMARY:Taglio — Barberia\r\n")
        ->toContain("LOCATION:Via Roma 1\\, 00100 Roma (RM)\r\n")
        ->toContain("DESCRIPTION:Con: Anna\\nTelefono: +39 06 123\r\n")
        ->toContain("STATUS:TENTATIVE\r\n")
        ->and(preg_match("/(?<!\r)\n/", $ics))->toBe(0);
});

it('escapes backslashes, semicolons, commas and newlines and drops control characters', function () {
    expect(IcsCalendar::escape("a\\b;c,d\r\ne\nf\x07g"))->toBe('a\\\\b\\;c\\,d\\ne\\nfg');
});

it('folds lines longer than 75 octets without splitting UTF-8 characters', function () {
    $line = 'DESCRIPTION:'.str_repeat('è', 100); // 12 + 200 octets
    $folded = IcsCalendar::fold($line);
    $parts = explode("\r\n", $folded);

    expect(count($parts))->toBeGreaterThan(2);
    foreach ($parts as $i => $part) {
        expect(strlen($part))->toBeLessThanOrEqual(75)
            ->and(mb_check_encoding($part, 'UTF-8'))->toBeTrue();
        if ($i > 0) {
            expect($part)->toStartWith(' ');
        }
    }

    // Unfolding gives back the original line.
    expect(str_replace("\r\n ", '', $folded))->toBe($line)
        ->and(IcsCalendar::fold('SUMMARY:short'))->toBe('SUMMARY:short');
});

it('folds an exactly 75-octet line not at all and a 76-octet line once', function () {
    expect(IcsCalendar::fold(str_repeat('a', 75)))->toBe(str_repeat('a', 75))
        ->and(IcsCalendar::fold(str_repeat('a', 76)))->toBe(str_repeat('a', 75)."\r\n a");
});
