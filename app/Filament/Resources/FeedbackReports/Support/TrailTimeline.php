<?php

declare(strict_types=1);

namespace App\Filament\Resources\FeedbackReports\Support;

use App\Support\DateFormat;
use Carbon\CarbonImmutable;

/**
 * Merges the server and browser trails of a feedback report into one chronological timeline for the
 * admin view (docs/10-PILOT-FEEDBACK.md §6–7). Pure: no DB, no request; texts through lang/it/admin.php.
 *
 * Server events carry `at` in unix seconds, browser events in unix milliseconds: both are compared in ms.
 * The trails were validated before storage, but every value is still type-checked here (malformed entries
 * are skipped) and the output is plain text, escaped by the Blade view.
 */
final class TrailTimeline
{
    public const string SERVER = 'server';

    public const string BROWSER = 'browser';

    private function __construct() {}

    /**
     * @param  array<array-key, mixed>|null  $server
     * @param  array<array-key, mixed>|null  $browser
     * @return list<array{at_ms: int, time: string, source: string, source_label: string, description: string, count: int, request_id: ?string, is_problem: bool}>
     */
    public static function build(?array $server, ?array $browser, string $timezone = DateFormat::DEFAULT_TIMEZONE): array
    {
        $rows = [];

        foreach ($server ?? [] as $event) {
            if (is_array($event) && is_int($event['at'] ?? null)) {
                $rows[] = self::row($event['at'] * 1000, self::SERVER, self::describeServer($event), $event, $timezone);
            }
        }

        foreach ($browser ?? [] as $event) {
            if (is_array($event) && is_int($event['at'] ?? null)) {
                $rows[] = self::row($event['at'], self::BROWSER, self::describeBrowser($event), $event, $timezone);
            }
        }

        // Stable: on equal times the server row (the request) comes before the browser reaction.
        usort($rows, fn (array $a, array $b): int => $a['at_ms'] <=> $b['at_ms']);

        return $rows;
    }

    /**
     * "GET /cerca → 200 · search · public.search.searchArea"
     *
     * @param  array<array-key, mixed>  $event
     */
    public static function describeServer(array $event): string
    {
        $parts = [trim(self::string($event['method'] ?? '').' '.self::string($event['path'] ?? '')).' → '.self::scalar($event['status'] ?? '?')];

        $route = self::string($event['route'] ?? null);
        if ($route !== '') {
            $parts[] = $route;
        }

        $calls = is_array($event['calls'] ?? null) ? array_values(array_filter($event['calls'], 'is_string')) : [];
        if ($calls !== []) {
            $parts[] = implode(', ', $calls);
        }

        return implode(' · ', $parts);
    }

    /**
     * "pagina /cerca", "clic button · wire:save", "errore JS: …", "richiesta fallita 500 /livewire/update"
     *
     * @param  array<array-key, mixed>  $event
     */
    public static function describeBrowser(array $event): string
    {
        return match ($event['type'] ?? null) {
            'view' => __('admin.feedback.trail.view', ['path' => self::string($event['path'] ?? '')]),
            'click' => self::describeClick($event),
            'error' => self::describeError($event),
            'http' => __('admin.feedback.trail.http', [
                'status' => ($event['status'] ?? null) === 'network' ? __('admin.feedback.trail.network') : self::scalar($event['status'] ?? '?'),
                'path' => self::string($event['path'] ?? ''),
            ]),
            default => __('admin.feedback.trail.unknown'),
        };
    }

    /**
     * @param  array<array-key, mixed>  $event
     */
    private static function describeClick(array $event): string
    {
        $parts = [__('admin.feedback.trail.click', ['tag' => self::string($event['tag'] ?? '') ?: '?'])];

        $wire = self::string($event['wire'] ?? null);
        if ($wire !== '') {
            $parts[] = 'wire:'.$wire;
        }

        $href = self::string($event['href'] ?? null);
        if ($href !== '') {
            $parts[] = '→ '.$href;
        }

        return implode(' · ', $parts);
    }

    /**
     * @param  array<array-key, mixed>  $event
     */
    private static function describeError(array $event): string
    {
        $text = __('admin.feedback.trail.error', ['message' => self::string($event['message'] ?? '')]);
        $file = self::string($event['file'] ?? null);

        if ($file !== '') {
            $line = $event['line'] ?? null;
            $text .= ' ('.$file.(is_int($line) ? ':'.$line : '').')';
        }

        return $text;
    }

    /**
     * @param  array<array-key, mixed>  $event
     * @return array{at_ms: int, time: string, source: string, source_label: string, description: string, count: int, request_id: ?string, is_problem: bool}
     */
    private static function row(int $atMs, string $source, string $description, array $event, string $timezone): array
    {
        $n = $event['n'] ?? 1;
        $rid = self::string($event['rid'] ?? null);

        return [
            'at_ms' => $atMs,
            'time' => CarbonImmutable::createFromTimestampMs($atMs, 'UTC')->setTimezone($timezone)->format('H:i:s'),
            'source' => $source,
            'source_label' => __('admin.feedback.trail.sources.'.$source),
            'description' => $description,
            'count' => is_int($n) && $n > 1 ? $n : 1,
            'request_id' => $source === self::SERVER && $rid !== '' ? $rid : null,
            'is_problem' => self::isProblem($source, $event),
        ];
    }

    /**
     * Server responses ≥ 400, JS errors and failed browser requests are highlighted.
     *
     * @param  array<array-key, mixed>  $event
     */
    private static function isProblem(string $source, array $event): bool
    {
        if ($source === self::SERVER) {
            return is_int($event['status'] ?? null) && $event['status'] >= 400;
        }

        return in_array($event['type'] ?? null, ['error', 'http'], true);
    }

    private static function string(mixed $value): string
    {
        return is_string($value) ? $value : '';
    }

    private static function scalar(mixed $value): string
    {
        return is_int($value) || is_string($value) ? (string) $value : '?';
    }
}
