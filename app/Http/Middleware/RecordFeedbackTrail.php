<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Domain\Feedback\ServerTrail;
use App\Domain\Feedback\TrailRedactor;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use Livewire\Livewire;
use Symfony\Component\HttpFoundation\Response;

/**
 * `web` group: records each request in the session feedback trail (docs/10-PILOT-FEEDBACK.md §6.1).
 * No-op when `avanti.feedback.enabled` is off (checked per request, so it can be toggled at runtime/in tests).
 *
 * One event per request, after the response is known:
 * - normal requests: method = the HTTP method, path = the request path (+ query), route = the route name;
 * - Livewire update requests: method = "LW", path = the page the components live on (Livewire::originalPath()),
 *   route = null (the update route says nothing), calls = the Livewire methods called (`component.method`).
 * Paths are redacted with TrailRedactor.
 *
 * Skipped: Filament (`admin`, `admin/*`, also Livewire requests coming from an admin page), Livewire file
 * upload/preview endpoints, `up`, Livewire requests made only by the feedback widget, and requests without a
 * started session.
 */
final class RecordFeedbackTrail
{
    public const string LIVEWIRE_METHOD = 'LW';

    public function __construct(private readonly ServerTrail $trail) {}

    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        // The collector is scoped, but several requests can share one container (tests): start empty.
        $this->trail->resetCalls();

        $response = $next($request);

        if (! ServerTrail::enabled() || ! $request->hasSession() || ! $request->session()->isStarted()) {
            return $response;
        }

        $event = $this->event($request, $response);

        if ($event !== null) {
            $this->trail->push($request->session(), $event);
        }

        return $response;
    }

    /**
     * @return array{at: int, method: string, path: string, route: ?string, status: int, rid: string, calls: list<string>}|null
     */
    private function event(Request $request, Response $response): ?array
    {
        $route = $request->route();
        $routeName = $route instanceof Route ? $route->getName() : null;

        if ($request->is('up') || in_array($routeName, ['livewire.upload-file', 'livewire.preview-file'], true)) {
            return null;
        }

        $livewire = Livewire::isLivewireRequest() && is_string($routeName) && str_ends_with($routeName, 'livewire.update');

        if ($livewire) {
            $path = trim((string) Livewire::originalPath(), '/');

            if ($this->onlyWidget($request)) {
                return null;
            }
        } else {
            $path = $request->path();
        }

        $path = $path === '' ? '/' : $path;

        if ($path === 'admin' || str_starts_with($path, 'admin/')) {
            return null;
        }

        $query = $livewire ? '' : (string) $request->getQueryString();
        $fullPath = '/'.ltrim($path, '/').($query !== '' ? '?'.$query : '');

        return [
            'at' => time(),
            'method' => $livewire ? self::LIVEWIRE_METHOD : $request->method(),
            'path' => mb_substr(app(TrailRedactor::class)->redact($fullPath), 0, TrailRedactor::MAX_URL),
            'route' => $livewire ? null : $routeName,
            'status' => $response->getStatusCode(),
            'rid' => AssignRequestId::current($request) ?? '',
            'calls' => $this->trail->calls(),
        ];
    }

    /** True when every component in this Livewire request is the feedback widget. */
    private function onlyWidget(Request $request): bool
    {
        $components = $request->input('components');

        if (! is_array($components) || $components === []) {
            return false;
        }

        foreach ($components as $component) {
            $snapshot = is_array($component) && is_string($component['snapshot'] ?? null)
                ? json_decode($component['snapshot'], true)
                : null;

            if (data_get($snapshot, 'memo.name') !== ServerTrail::WIDGET_COMPONENT) {
                return false;
            }
        }

        return true;
    }
}
