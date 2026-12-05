<?php

declare(strict_types=1);

namespace App\Domain\Feedback;

use Illuminate\Contracts\Session\Session;

/**
 * Server side of the feedback trail (docs/10-PILOT-FEEDBACK.md §6.1).
 *
 * - Session ring buffer (`feedback.trail`) of the last `avanti.feedback.trail_size` requests, filled by
 *   App\Http\Middleware\RecordFeedbackTrail. Consecutive identical events (same method, path, route, status and
 *   calls, e.g. the calendar poll) are collapsed into one: `n` is incremented, `at` and `rid` take the latest values.
 * - Request-scoped collector of the Livewire methods called in this request (`component.method`, never the
 *   parameters), fed by the `call` listener registered in AppServiceProvider. Bound as `scoped`, so it starts empty
 *   on every request / job.
 *
 * @phpstan-type TrailEvent array{at: int, method: string, path: string, route: ?string, status: int, rid: string, calls: list<string>, n: int}
 */
final class ServerTrail
{
    public const string SESSION_KEY = 'feedback.trail';

    /** Livewire component name of the feedback widget: its calls are never recorded. */
    public const string WIDGET_COMPONENT = 'feedback.report-widget';

    /** Calls recorded per request (a Livewire request can bundle many). */
    private const int MAX_CALLS = 20;

    /** @var list<string> */
    private array $calls = [];

    public static function enabled(): bool
    {
        return (bool) config('avanti.feedback.enabled', false);
    }

    public static function size(): int
    {
        return max(1, (int) config('avanti.feedback.trail_size', 30));
    }

    /** Records one Livewire method call of this request (the feedback widget's own calls are ignored). */
    public function recordCall(string $component, string $method): void
    {
        if ($component === self::WIDGET_COMPONENT || count($this->calls) >= self::MAX_CALLS) {
            return;
        }

        $this->calls[] = mb_substr($component.'.'.$method, 0, 120);
    }

    public function resetCalls(): void
    {
        $this->calls = [];
    }

    /**
     * @return list<string>
     */
    public function calls(): array
    {
        return $this->calls;
    }

    /**
     * Adds an event to the session buffer, collapsing it into the last one when identical.
     *
     * @param  array{at: int, method: string, path: string, route: ?string, status: int, rid: string, calls: list<string>}  $event
     */
    public function push(Session $session, array $event): void
    {
        $trail = $this->get($session);
        $last = $trail === [] ? null : $trail[count($trail) - 1];

        if ($last !== null && $this->sameAs($last, $event)) {
            $last['n']++;
            $last['at'] = $event['at'];
            $last['rid'] = $event['rid'];
            $trail[count($trail) - 1] = $last;
        } else {
            $trail[] = [...$event, 'n' => 1];
            $trail = array_slice($trail, -self::size());
        }

        $session->put(self::SESSION_KEY, $trail);
    }

    /**
     * The buffer, oldest first (malformed entries dropped).
     *
     * @return list<TrailEvent>
     */
    public function get(Session $session): array
    {
        $trail = $session->get(self::SESSION_KEY);

        if (! is_array($trail)) {
            return [];
        }

        $events = [];

        foreach ($trail as $event) {
            if (! is_array($event) || ! is_int($event['at'] ?? null) || ! is_string($event['method'] ?? null)
                || ! is_string($event['path'] ?? null) || ! is_int($event['status'] ?? null)) {
                continue;
            }

            $events[] = [
                'at' => $event['at'],
                'method' => $event['method'],
                'path' => $event['path'],
                'route' => is_string($event['route'] ?? null) ? $event['route'] : null,
                'status' => $event['status'],
                'rid' => is_string($event['rid'] ?? null) ? $event['rid'] : '',
                'calls' => is_array($event['calls'] ?? null) ? array_values(array_filter($event['calls'], 'is_string')) : [],
                'n' => is_int($event['n'] ?? null) ? max(1, $event['n']) : 1,
            ];
        }

        return $events;
    }

    public function clear(Session $session): void
    {
        $session->forget(self::SESSION_KEY);
    }

    /**
     * @param  TrailEvent  $last
     * @param  array{method: string, path: string, route: ?string, status: int, calls: list<string>}  $event
     */
    private function sameAs(array $last, array $event): bool
    {
        return $last['method'] === $event['method']
            && $last['path'] === $event['path']
            && $last['route'] === $event['route']
            && $last['status'] === $event['status']
            && $last['calls'] === $event['calls'];
    }
}
