<?php

declare(strict_types=1);

namespace App\Support;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * Minimal RFC 5545 writer (no package): one VCALENDAR with VEVENTs, times in UTC ("…Z"), CRLF line
 * endings, TEXT values escaped (\\ ; , newline) and content lines folded at 75 octets without splitting
 * a UTF-8 character.
 */
final class IcsCalendar
{
    private const string CRLF = "\r\n";

    private const int MAX_OCTETS = 75;

    /** @var list<list<string>> */
    private array $events = [];

    public function __construct(private readonly string $productId = '-//Avanti//Prenotazioni//IT') {}

    /**
     * @param  'CONFIRMED'|'TENTATIVE'|'CANCELLED'  $status
     */
    public function addEvent(
        string $uid,
        CarbonInterface $start,
        CarbonInterface $end,
        string $summary,
        ?string $location = null,
        ?string $description = null,
        string $status = 'CONFIRMED',
        ?CarbonInterface $stamp = null,
        ?string $url = null,
    ): self {
        $lines = [
            'BEGIN:VEVENT',
            'UID:'.self::escape($uid),
            'DTSTAMP:'.self::utc($stamp ?? CarbonImmutable::now()),
            'DTSTART:'.self::utc($start),
            'DTEND:'.self::utc($end),
            'SUMMARY:'.self::escape($summary),
        ];

        if ($location !== null && $location !== '') {
            $lines[] = 'LOCATION:'.self::escape($location);
        }

        if ($description !== null && $description !== '') {
            $lines[] = 'DESCRIPTION:'.self::escape($description);
        }

        if ($url !== null && $url !== '') {
            $lines[] = 'URL:'.$url;
        }

        $lines[] = 'STATUS:'.$status;
        $lines[] = 'END:VEVENT';

        $this->events[] = $lines;

        return $this;
    }

    public function render(): string
    {
        $lines = [
            'BEGIN:VCALENDAR',
            'VERSION:2.0',
            'PRODID:'.$this->productId,
            'CALSCALE:GREGORIAN',
            'METHOD:PUBLISH',
            ...array_merge(...$this->events),
            'END:VCALENDAR',
        ];

        return implode(self::CRLF, array_map(self::fold(...), $lines)).self::CRLF;
    }

    /** TEXT value escaping (RFC 5545 §3.3.11). */
    public static function escape(string $value): string
    {
        $value = str_replace(['\\', ';', ',', "\r\n", "\r", "\n"], ['\\\\', '\\;', '\\,', '\n', '\n', '\n'], $value);

        // Other control characters are not allowed in TEXT values.
        return (string) preg_replace('/[\x00-\x08\x0B-\x1F\x7F]/u', '', $value);
    }

    /** "20270111T080000Z" */
    public static function utc(CarbonInterface $at): string
    {
        return CarbonImmutable::instance($at)->utc()->format('Ymd\THis\Z');
    }

    /** Folds a content line: at most 75 octets per physical line, continuation lines start with one space. */
    public static function fold(string $line): string
    {
        if (strlen($line) <= self::MAX_OCTETS) {
            return $line;
        }

        $parts = [];
        $current = '';
        $limit = self::MAX_OCTETS;

        foreach (mb_str_split($line, 1, 'UTF-8') as $char) {
            if (strlen($current) + strlen($char) > $limit) {
                $parts[] = $current;
                $current = '';
                $limit = self::MAX_OCTETS - 1; // the leading space counts
            }

            $current .= $char;
        }

        $parts[] = $current;

        return implode(self::CRLF.' ', $parts);
    }
}
