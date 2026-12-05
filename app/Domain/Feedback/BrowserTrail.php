<?php

declare(strict_types=1);

namespace App\Domain\Feedback;

/**
 * Validates the browser trail sent with a report (docs/10-PILOT-FEEDBACK.md §6.2, §6.4). The payload is untrusted:
 * only the last 30 events are kept, only known types and keys, strings truncated, paths reduced to same-origin and
 * redacted. Anything else is dropped silently (a bad event never blocks a report).
 *
 * Event shapes (all with `at`: unix ms, `n`: repeat count ≥ 1):
 * - view:  {path}
 * - click: {tag, wire?, href?}        tag = element name, wire = wire:click/wire:submit method, href = link path
 * - error: {message, file?, line?}    message ≤ 200 characters
 * - http:  {status, path}             status = HTTP status (int) or "network"
 */
final class BrowserTrail
{
    public const int MAX_EVENTS = 30;

    public const int MAX_MESSAGE = 200;

    private const int MAX_FILE = 200;

    private const int MAX_COUNT = 100000;

    public function __construct(private readonly TrailRedactor $redactor) {}

    /**
     * @return list<array<string, int|string>>
     */
    public function sanitise(mixed $payload, string $host): array
    {
        if (! is_array($payload)) {
            return [];
        }

        $events = [];

        foreach (array_slice(array_values($payload), -self::MAX_EVENTS) as $raw) {
            $event = is_array($raw) ? $this->event($raw, $host) : null;

            if ($event !== null) {
                $events[] = $event;
            }
        }

        return $events;
    }

    /**
     * @param  array<mixed>  $raw
     * @return array<string, int|string>|null
     */
    private function event(array $raw, string $host): ?array
    {
        $at = $this->int($raw['at'] ?? null, 0, PHP_INT_MAX);

        if ($at === null) {
            return null;
        }

        $n = $this->int($raw['n'] ?? 1, 1, self::MAX_COUNT) ?? 1;
        $type = $raw['type'] ?? null;

        $details = match ($type) {
            'view' => $this->view($raw, $host),
            'click' => $this->click($raw, $host),
            'error' => $this->error($raw),
            'http' => $this->http($raw, $host),
            default => null,
        };

        if ($details === null) {
            return null;
        }

        return ['at' => $at, 'type' => $type, ...$details, 'n' => $n];
    }

    /**
     * @param  array<mixed>  $raw
     * @return array<string, int|string>|null
     */
    private function view(array $raw, string $host): ?array
    {
        $path = $this->redactor->sameOriginPath($raw['path'] ?? null, $host);

        return $path === null ? null : ['path' => $path];
    }

    /**
     * @param  array<mixed>  $raw
     * @return array<string, int|string>|null
     */
    private function click(array $raw, string $host): ?array
    {
        $tag = $raw['tag'] ?? null;

        if (! is_string($tag) || preg_match('/^[a-z][a-z0-9-]{0,19}$/', $tag = strtolower($tag)) !== 1) {
            return null;
        }

        $event = ['tag' => $tag];

        $wire = $raw['wire'] ?? null;
        if (is_string($wire) && preg_match('/^[A-Za-z_$][A-Za-z0-9_$.]{0,63}$/', $wire) === 1) {
            $event['wire'] = $wire;
        }

        $href = $this->redactor->sameOriginPath($raw['href'] ?? null, $host);
        if ($href !== null) {
            $event['href'] = $href;
        }

        return $event;
    }

    /**
     * @param  array<mixed>  $raw
     * @return array<string, int|string>|null
     */
    private function error(array $raw): ?array
    {
        $message = $raw['message'] ?? null;

        if (! is_string($message) || trim($message) === '') {
            return null;
        }

        $event = ['message' => $this->text($message, self::MAX_MESSAGE)];

        $file = $raw['file'] ?? null;
        if (is_string($file) && trim($file) !== '') {
            // Only the path of the script, never a query (could carry tokens).
            $path = parse_url(trim($file), PHP_URL_PATH);
            if (is_string($path) && $path !== '') {
                $event['file'] = $this->text($path, self::MAX_FILE);
            }
        }

        $line = $this->int($raw['line'] ?? null, 0, 10_000_000);
        if ($line !== null) {
            $event['line'] = $line;
        }

        return $event;
    }

    /**
     * @param  array<mixed>  $raw
     * @return array<string, int|string>|null
     */
    private function http(array $raw, string $host): ?array
    {
        $status = $raw['status'] ?? null;

        if ($status !== 'network') {
            $status = $this->int($status, 100, 599);
        }

        $path = $this->redactor->sameOriginPath($raw['path'] ?? null, $host);

        if ($status === null || $path === null) {
            return null;
        }

        return ['status' => $status, 'path' => $path];
    }

    private function int(mixed $value, int $min, int $max): ?int
    {
        if (is_float($value) && is_finite($value) && abs($value) < 9.0e15 && floor($value) === $value) {
            $value = (int) $value;
        }

        if (! is_int($value) || $value < $min || $value > $max) {
            return null;
        }

        return $value;
    }

    private function text(string $value, int $max): string
    {
        $value = (string) preg_replace('/[\x00-\x1F\x7F]+/u', ' ', $value);

        return mb_substr(trim($value), 0, $max);
    }
}
